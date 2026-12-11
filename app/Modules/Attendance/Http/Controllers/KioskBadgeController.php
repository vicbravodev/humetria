<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Http\Controllers;

use App\Modules\Attendance\Actions\ConfirmWeek;
use App\Modules\Attendance\Actions\DisputeWeek;
use App\Modules\Attendance\Actions\RecordMark;
use App\Modules\Attendance\Data\MarkContext;
use App\Modules\Attendance\Data\Position;
use App\Modules\Attendance\Enums\MarkMethod;
use App\Modules\Attendance\Enums\OutOfZoneRule;
use App\Modules\Attendance\Exceptions\InvalidMarkSequence;
use App\Modules\Attendance\Exceptions\MarkRejected;
use App\Modules\Attendance\Exceptions\WeekRejected;
use App\Modules\Attendance\Http\Requests\KioskBadgeRequest;
use App\Modules\Attendance\Http\Requests\KioskStepRequest;
use App\Modules\Attendance\Models\KioskDevice;
use App\Modules\Attendance\Support\AgreementSignableSource;
use App\Modules\Attendance\Support\AgreementStatus;
use App\Modules\Attendance\Support\CenterPolicy;
use App\Modules\Attendance\Support\CurrentAgreement;
use App\Modules\Attendance\Support\KioskTicket;
use App\Modules\Attendance\Support\PersonCenters;
use App\Modules\Attendance\Support\PersonWeek;
use App\Modules\Attendance\Support\PunchDay;
use App\Modules\Attendance\Support\WeekPeriod;
use App\Modules\Organization\Contracts\Roster;
use App\Modules\Organization\Data\RosterEntry;
use App\Modules\Tenancy\Contracts\Timezones;
use App\Modules\Tenancy\Contracts\WorkCenters;
use App\Modules\WorkerAccess\Contracts\WorkerBadges;
use App\Modules\WorkerAccess\Data\BadgeSigned;
use Carbon\CarbonImmutable;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * The center's tablet with a badge and a PIN (criterios 4.2, 5.1, 5.2 and 5.5, enmienda C); the agreement is signed apart, at
 * «Documentos por firmar» of the same screen. Only a screen of the company in use,
 * of a center in use, that RH allowed to take marks (its httpOnly cookie) gets past the first line; anything else is the same
 * 404, before a badge is read. A badge and its PIN name the person; every way they fail gets `not_recognized` and nothing else.
 * The screen remembers nobody: every answer after the PIN hands out a ticket of one use (KioskTicket) for the next step, and a
 * ticket that is spent, of another screen, expired, or whose badge is no longer good gets `start_over`. A mark takes no position:
 * the screen is the place (criterio 3.4); it is taken only with a connection (3.3.1). Logs carry ids only.
 */
final readonly class KioskBadgeController
{
    public function __construct(private WorkerBadges $badges, private Roster $roster, private Timezones $timezones, private WorkCenters $workCenters, private AgreementStatus $agreements, private CurrentAgreement $agreement) {}

    public function identify(KioskBadgeRequest $request): JsonResponse
    {
        $kiosk = $this->screen($request);

        return $this->opened($kiosk, $this->badges->verify($request->badge(), $request->pin()));
    }

    /** The first time, or after RH cleared the PIN: the person chooses it (only while the badge has none). */
    public function first(KioskBadgeRequest $request): JsonResponse
    {
        $kiosk = $this->screen($request);

        return $this->opened($kiosk, $this->badges->choosePin($request->badge(), $request->pin()));
    }

    public function mark(KioskStepRequest $request, RecordMark $record): JsonResponse
    {
        [$kiosk, $signed, $person] = $this->step($request);
        $timezone = $this->timezones->forCenter($person->workCenterId);

        try {
            // The agreement first, as in Marcar: a person who has not accepted it is not told about the center for nothing. It is
            // signed with its acta at «Documentos por firmar» of this same screen, never in these steps.
            if (! $this->agreements->accepted($person->id)) {
                throw new MarkRejected('agreement_not_accepted');
            }

            $context = $this->context($kiosk, $person, $signed->badgeId, $request->position());
            $record->handle($person->id, $request->type(), $context);
        } catch (MarkRejected|InvalidMarkSequence $rejected) {
            Log::info('attendance.kiosk_mark_rejected', ['employee_id' => $person->id, 'badge_id' => $signed->badgeId, 'kiosk_id' => $kiosk->id, 'type' => $request->type()->value, 'reason' => $rejected->reason]);

            return self::json([
                'reason' => $rejected->reason,
                'name' => $person->name,
                'next' => PunchDay::of($person->id, $timezone)['next'],
                ...($rejected->reason === 'agreement_not_accepted' ? ['agreement' => $this->text()] : []),
                'ticket' => KioskTicket::issue($kiosk->id, $signed->badgeId),
            ], 422);
        }

        return self::json([
            'name' => $person->name,
            ...PunchDay::of($person->id, $timezone),
            'flag' => match (true) {
                $context->awayCenterId !== null => 'away_center',
                $context->visitCenterId !== null => 'visit',
                default => null,
            },
            'evidence' => $context->method->evidence()->value,
            'ticket' => KioskTicket::issue($kiosk->id, $signed->badgeId),
        ]);
    }

    /** The week under way or the last one over (by default): the only two the tablet shows (criterio 8.1). */
    public function week(KioskStepRequest $request): JsonResponse
    {
        [$kiosk, $signed, $person] = $this->step($request);

        return self::json([...$this->view($person, $request->current()), 'ticket' => KioskTicket::issue($kiosk->id, $signed->badgeId)]);
    }

    public function confirm(KioskStepRequest $request, ConfirmWeek $confirm): JsonResponse
    {
        [$kiosk, $signed, $person] = $this->step($request);

        try {
            $confirm->handle($person->id, $this->weekStart($person, $request->current()), null, $request->digest(), $signed->badgeId);
        } catch (WeekRejected $rejected) {
            return $this->weekRefused($rejected, $kiosk, $signed, $person, $request->current());
        }

        return self::json([...$this->view($person, $request->current()), 'ticket' => KioskTicket::issue($kiosk->id, $signed->badgeId)]);
    }

    public function dispute(KioskStepRequest $request, DisputeWeek $dispute): JsonResponse
    {
        [$kiosk, $signed, $person] = $this->step($request);

        try {
            $dispute->handle($person->id, $this->weekStart($person, $request->current()), $request->reason(), null, $request->digest(), $signed->badgeId);
        } catch (WeekRejected $rejected) {
            return $this->weekRefused($rejected, $kiosk, $signed, $person, $request->current());
        }

        return self::json([...$this->view($person, $request->current()), 'ticket' => KioskTicket::issue($kiosk->id, $signed->badgeId)]);
    }

    /** The screen of the cookie, in use, of a center in use, allowed to take marks; 404 for every other cause. */
    private function screen(Request $request): KioskDevice
    {
        $secret = $request->cookie(KioskController::COOKIE);
        $kiosk = is_string($secret) ? KioskDevice::findActive($secret) : null;

        abort_if($kiosk === null || ! $kiosk->may_punch || $this->workCenters->findActive($kiosk->work_center_id) === null, 404);

        return $kiosk;
    }

    /**
     * The screen, the badge and the person of a step after the PIN: the ticket spent at this screen, its badge still good.
     *
     * @return array{KioskDevice, BadgeSigned, RosterEntry}
     */
    private function step(KioskStepRequest $request): array
    {
        $kiosk = $this->screen($request);
        $badgeId = KioskTicket::spend($request->ticket(), $kiosk->id);
        $signed = $badgeId === null ? null : $this->badges->stillValid($badgeId);
        $person = $signed === null ? null : $this->roster->find($signed->employeeId);

        if ($signed === null || $person === null) {
            throw new HttpResponseException(self::json(['reason' => 'start_over'], 422));
        }

        return [$kiosk, $signed, $person];
    }

    private function opened(KioskDevice $kiosk, ?BadgeSigned $signed): JsonResponse
    {
        $person = $signed === null ? null : $this->roster->find($signed->employeeId);

        if ($signed === null || $person === null) {
            // The screen only: never the badge, the PIN nor the address.
            Log::info('attendance.kiosk_badge_refused', ['kiosk_id' => $kiosk->id]);

            return self::json(['reason' => 'not_recognized'], 422);
        }

        return $this->state($kiosk, $signed, $person);
    }

    /** Who the badge named, their day and next steps, the agreement while it waits for their signature, and the ticket of the next step. */
    private function state(KioskDevice $kiosk, BadgeSigned $signed, RosterEntry $person): JsonResponse
    {
        return self::json([
            'name' => $person->name,
            ...PunchDay::of($person->id, $this->timezones->forCenter($person->workCenterId)),
            'agreement' => $this->agreements->accepted($person->id) ? null : $this->text(),
            'ticket' => KioskTicket::issue($kiosk->id, $signed->badgeId),
        ]);
    }

    /**
     * The mark at this screen (criterio 4.2), with where the tablet read itself (criterio 3.4): at the person's own center, plain; at a center enabled for them, «De visita»; at
     * any other, «fuera de su centro» where the rules of their own center allow and flag it, refused where they block.
     *
     * @throws MarkRejected
     */
    private function context(KioskDevice $kiosk, RosterEntry $person, string $badgeId, ?Position $position): MarkContext
    {
        // The tablet's own position, never the person's: no mark is taken without coordinates (Victor, 2026-12-10).
        if ($position === null) {
            throw new MarkRejected('no_location');
        }

        $center = $kiosk->work_center_id;
        $elsewhere = $center !== $person->workCenterId;
        $visit = $elsewhere && in_array($center, PersonCenters::of($person->id, $person->workCenterId), true);

        if ($elsewhere && ! $visit && CenterPolicy::for($person->workCenterId)->out_of_zone !== OutOfZoneRule::AllowAndFlag) {
            throw new MarkRejected('other_center');
        }

        return new MarkContext(
            MarkMethod::KioskBadge, null, $position->latitude, $position->longitude, $position->accuracyM, null, null,
            awayCenterId: $elsewhere && ! $visit ? $center : null,
            visitCenterId: $visit ? $center : null,
            badgeId: $badgeId,
            kioskId: $kiosk->id,
        );
    }

    /** @return array<string, mixed> */
    private function view(RosterEntry $person, bool $current): array
    {
        $view = array_diff_key(PersonWeek::view($person->id, $person->name, $this->period($person, $current)), ['disputed' => true]);

        return [
            ...$view,
            'which' => $current ? 'current' : 'previous',
            'canConfirm' => $view['status'] === 'pending' && $view['blocked'] === null,
            'canDispute' => in_array($view['status'], ['pending', 'confirmed'], true),
        ];
    }

    private function period(RosterEntry $person, bool $current): WeekPeriod
    {
        $now = CarbonImmutable::now();

        return WeekPeriod::containing($current ? $now : $now->subWeek(), $this->timezones->forCenter($person->workCenterId));
    }

    private function weekStart(RosterEntry $person, bool $current): CarbonImmutable
    {
        return CarbonImmutable::parse($this->period($person, $current)->start()->toDateString());
    }

    private function weekRefused(WeekRejected $rejected, KioskDevice $kiosk, BadgeSigned $signed, RosterEntry $person, bool $current): JsonResponse
    {
        return self::json([
            'reason' => $rejected->reason,
            ...(in_array($rejected->reason, ['week_changed', 'uncovered_days'], true) ? ['week' => $this->view($person, $current)] : []),
            'ticket' => KioskTicket::issue($kiosk->id, $signed->badgeId),
        ], 422);
    }

    /** @return array{version: int, body: string} */
    private function text(): array
    {
        $current = $this->agreement->get();

        return ['version' => $current->version, 'body' => AgreementSignableSource::text($current->body)];
    }

    /** @param  array<string, mixed>  $body */
    private static function json(array $body, int $status = 200): JsonResponse
    {
        return response()->json($body, $status)->header('Cache-Control', 'no-store, private');
    }
}
