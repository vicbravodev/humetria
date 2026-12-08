<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Http\Controllers;

use App\Modules\Attendance\Actions\RecordMark;
use App\Modules\Attendance\Enums\MarkType;
use App\Modules\Attendance\Enums\WorkMode;
use App\Modules\Attendance\Exceptions\InvalidMarkSequence;
use App\Modules\Attendance\Exceptions\MarkRejected;
use App\Modules\Attendance\Http\Requests\AppMarkRequest;
use App\Modules\Attendance\Models\AttendanceZone;
use App\Modules\Attendance\Support\AgreementSignableSource;
use App\Modules\Attendance\Support\AgreementStatus;
use App\Modules\Attendance\Support\CurrentAgreement;
use App\Modules\Attendance\Support\MarkPolicyCheck;
use App\Modules\Attendance\Support\MarkTaking;
use App\Modules\Attendance\Support\OfflineTicket;
use App\Modules\Attendance\Support\PunchDay;
use App\Modules\Attendance\Support\ScheduleTimeline;
use App\Modules\Organization\Contracts\Roster;
use App\Modules\Organization\Data\RosterEntry;
use App\Modules\Tenancy\Contracts\Timezones;
use App\Modules\Tenancy\Contracts\WorkCenters;
use App\Modules\WorkerAccess\Contracts\WorkerApp;
use App\Modules\WorkerAccess\Data\WorkerAppSigner;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Log;
use LogicException;

/**
 * Marcar from the app (contract docs/api/marcar.md), with the rules of the web's (MarkController): the company only from the
 * slug, the person only from the phone's session (never the body), and each mark signed by that phone's key over a challenge
 * given to it for marking: the session alone never marks (criterio 5.1). The person who has not accepted the current agreement
 * is refused first, with its text; then MarkTaking decides the center and how the policy takes the mark, and RecordMark stamps
 * the server's time and keeps the sequence. Logs carry ids and reasons only: never a position, the code or the key.
 */
final readonly class AppMarkController
{
    private const string PURPOSE = 'mark';

    public function __construct(private WorkerApp $app, private Roster $roster, private Timezones $timezones, private WorkCenters $workCenters, private AgreementStatus $agreements, private CurrentAgreement $agreement) {}

    /** What the screen needs: the person's center and its clock, how they mark, their day, and the agreement when it is pending. */
    public function show(): JsonResponse
    {
        [, $person] = $this->person();
        $timezone = $this->timezones->forCenter($person->workCenterId);
        $remote = ScheduleTimeline::of([$person->id])->on($person->id, CarbonImmutable::now($timezone))?->work_mode === WorkMode::Remote;

        return self::json([
            // The server's clock: the app's clock follows it, not the phone's.
            'now' => CarbonImmutable::now()->toIso8601ZuluString(),
            'center' => $this->workCenters->findActive($person->workCenterId)?->name,
            'timezone' => $timezone,
            'mode' => $remote ? 'remote' : 'onsite',
            ...PunchDay::of($person->id, $timezone),
            'qrTypes' => array_map(fn (MarkType $type): string => $type->value, MarkPolicyCheck::qrTypesOf($person, $timezone)),
            'zones' => $remote ? [] : self::zones($person->workCenterId),
            'agreement' => $this->agreements->accepted($person->id) ? null : $this->current(),
        ]);
    }

    public function challenge(): JsonResponse
    {
        $this->person();
        $challenge = $this->app->challenge(self::PURPOSE);

        return self::json(['challenge' => $challenge['challenge'], 'challengeExpiresAt' => $challenge['expiresAt']->toIso8601ZuluString()]);
    }

    /**
     * A batch of tickets to mark without a connection and what the phone needs with them (contract docs/api/jornada.md §4): each
     * ticket is good for one mark, signed apart by this phone's key when there is no connection.
     */
    public function tickets(OfflineTicket $tickets): JsonResponse
    {
        [, $person] = $this->person();

        return self::json(['tickets' => $tickets->batch($person->id), 'context' => $tickets->context($person)]);
    }

    public function store(AppMarkRequest $request, MarkTaking $taking, RecordMark $record): JsonResponse
    {
        [$signer, $person] = $this->person();
        $verified = $this->app->verify(self::PURPOSE, $request->string('challenge')->toString(), $request->string('signature')->toString());

        if ($verified !== 'signed') {
            Log::warning('attendance.app_mark_unverified', ['employee_id' => $person->id, 'key_id' => $signer->credentialId, 'reason' => $verified]);

            return self::json(['code' => $verified], 422);
        }

        $timezone = $this->timezones->forCenter($person->workCenterId);
        $scene = $taking->scene($person, $request->qr(), null, $request->position());

        try {
            // The agreement first: a person who has not accepted it is not sent to fix the code or the position for nothing.
            if (! $this->agreements->accepted($person->id)) {
                throw new MarkRejected('agreement_not_accepted');
            }

            $schedule = ScheduleTimeline::of([$person->id])->on($person->id, CarbonImmutable::now($timezone));
            $context = $taking->context($person, $scene, $schedule, $request->position(), $signer->credentialId, $request->type());
            $record->handle($person->id, $request->type(), $context);
        } catch (MarkRejected|InvalidMarkSequence $rejected) {
            Log::info('attendance.mark_rejected', ['employee_id' => $person->id, 'key_id' => $signer->credentialId, 'type' => $request->type()->value, 'reason' => $rejected->reason, 'via' => 'app']);

            return self::json([
                'code' => 'mark_rejected',
                'reason' => $rejected->reason,
                'next' => PunchDay::of($person->id, $timezone)['next'],
                ...($rejected->reason === 'agreement_not_accepted' ? ['agreement' => $this->current()] : []),
                // Whose code it was, for the app to send the person to the one of their center.
                ...($rejected->reason === 'qr_other_center' && $scene->away !== null ? ['center' => $scene->away->name] : []),
            ], 422);
        }

        return self::json([
            ...PunchDay::of($person->id, $timezone),
            'flag' => MarkTaking::flag($context, $scene),
            'evidence' => $context->method->evidence()->value,
        ], 201);
    }

    /**
     * The phone and the person of the session (the `worker.app` middleware let only an active one through).
     *
     * @return array{WorkerAppSigner, RosterEntry}
     */
    private function person(): array
    {
        $signer = $this->app->current() ?? throw new LogicException('This route takes no session of the app.');

        return [$signer, $this->roster->find($signer->employeeId) ?? abort(404)];
    }

    /**
     * The circles of the person's own center, for the phone to remind them to mark when they arrive (geofence on the phone: the
     * position never leaves it for this).
     *
     * @return array<int, array{latitude: float, longitude: float, radius: int}>
     */
    private static function zones(string $workCenterId): array
    {
        return AttendanceZone::query()->where('work_center_id', $workCenterId)->orderBy('name')->orderBy('id')->get()
            ->map(fn (AttendanceZone $zone): array => ['latitude' => $zone->latitude, 'longitude' => $zone->longitude, 'radius' => $zone->radius_m])
            ->values()->all();
    }

    /** @return array{version: int, body: string} the current agreement, to read and sign */
    private function current(): array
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
