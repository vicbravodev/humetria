<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Http\Controllers;

use App\Modules\Attendance\Actions\RecordMark;
use App\Modules\Attendance\Data\MarkContext;
use App\Modules\Attendance\Data\Position;
use App\Modules\Attendance\Enums\MarkMethod;
use App\Modules\Attendance\Enums\MarkType;
use App\Modules\Attendance\Enums\WorkMode;
use App\Modules\Attendance\Exceptions\InvalidMarkSequence;
use App\Modules\Attendance\Exceptions\MarkRejected;
use App\Modules\Attendance\Http\Middleware\AttachOfflineTickets;
use App\Modules\Attendance\Http\Requests\MarkRequest;
use App\Modules\Attendance\Models\AttendanceCenterMode;
use App\Modules\Attendance\Models\AttendanceSchedule;
use App\Modules\Attendance\Models\AttendanceZone;
use App\Modules\Attendance\Models\KioskDevice;
use App\Modules\Attendance\Support\AgreementSignableSource;
use App\Modules\Attendance\Support\AgreementStatus;
use App\Modules\Attendance\Support\CenterPolicy;
use App\Modules\Attendance\Support\CompanyPolicy;
use App\Modules\Attendance\Support\CurrentAgreement;
use App\Modules\Attendance\Support\Geofence;
use App\Modules\Attendance\Support\MarkPolicyCheck;
use App\Modules\Attendance\Support\PersonCenters;
use App\Modules\Attendance\Support\PunchDay;
use App\Modules\Attendance\Support\PunchMemory;
use App\Modules\Attendance\Support\QrToken;
use App\Modules\Attendance\Support\ReturnToWork;
use App\Modules\Attendance\Support\ScheduleTimeline;
use App\Modules\Organization\Contracts\Roster;
use App\Modules\Organization\Data\RosterEntry;
use App\Modules\Tenancy\Contracts\Companies;
use App\Modules\Tenancy\Contracts\CurrentTenant;
use App\Modules\Tenancy\Contracts\Timezones;
use App\Modules\Tenancy\Contracts\WorkCenters;
use App\Modules\Tenancy\Data\WorkCenterSummary;
use App\Modules\WorkerAccess\Contracts\PortalFrame;
use App\Modules\WorkerAccess\Contracts\WorkerCredentials;
use App\Modules\WorkerAccess\Contracts\WorkerSession;
use App\Modules\WorkerAccess\Contracts\WorkerSignatures;
use App\Modules\WorkerAccess\Contracts\WorkerSignIn;
use App\Modules\WorkerAccess\Data\WorkerIdentity;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/**
 * A person marks from their linked device, with no account (criterios 3.3, 4.2 to 4.4). The order of the checks:
 * the company only from the slug (ResolveDeviceTenant); the body validated; the signature verified against a challenge
 * given to this browser's session, which alone names the person (their key's user handle), never the body; the person's
 * current work center then decides which code and which zones count; a person who has not accepted the current
 * agreement is refused first, with its text to sign apart (criterio 5.1); the policy decides how the mark is taken
 * (MarkPolicyCheck); RecordMark stamps the server's time and keeps the sequence. A signature that does not verify, of a
 * revoked device, of a person who left or of another company gets the same 404. Logs carry ids and reasons only: never a
 * position, the code or the key.
 *
 * A verified signature opens the person's session by key (WorkerSignIn), as entering with the key does, and the phone then remembers
 * their name for 30 days: Marcar greets whoever marked here, the person of the session or the one remembered, with their name and next
 * step only. The browser's session also remembers who last marked in it for 10 minutes (config/attendance.php), only to offer their next
 * step (never their marks); «¿No es usted?» closes the session, forgets the name and them at once, and so does a person with no device in use or who left. Every answer to a
 * mark names the person the signature verified and their own next steps, so a second person on the same browser is
 * never shown the first one's.
 */
final readonly class MarkController
{
    /** The code this browser scanned when it opened the page, while it counted: its center and when (hallazgo 27). */
    private const string SCAN_KEY = 'attendance.scan';

    /** «¿No es usted?» said in this browser: the portal's person is not greeted until someone marks in it. */
    private const string DECLINED_KEY = 'attendance.declined';

    public function __construct(private Roster $roster, private Companies $companies, private CurrentTenant $tenant, private WorkerCredentials $credentials, private Timezones $timezones, private WorkCenters $workCenters, private WorkerSession $session, private WorkerSignIn $signIn) {}

    /**
     * The page that reads the device's position and the camera (the QR of the center's screen): the panel's
     * Permissions-Policy denies both, and SecurityHeaders opens them to their own origin for every page under `/me/{slug}`.
     */
    public function show(Request $request, string $tenant, PortalFrame $frame, AgreementStatus $agreements, CurrentAgreement $agreement): SymfonyResponse
    {
        $person = $this->remembered($request);
        $session = $this->session->current();
        // Who this page speaks to, for how they mark and their clock: who marked here, or else the person of the portal's
        // session (never shown as them: whoever taps signs).
        $known = $person ?? $this->fromPortal($session);
        // «¿No es usted?» stops greeting whom the phone remembers, until a session opens again (the person identified).
        $greeted = $person ?? ($session === null && $request->session()->get(self::DECLINED_KEY) === true ? null : $known);
        // The day and the clock of that person, in their center's zone; the company's before anyone is known.
        $timezone = $known === null ? $this->timezones->forTenant() : $this->timezones->forCenter($known->workCenterId);
        $q = $request->query('q');
        $qr = is_string($q) && $q !== '' && strlen($q) <= 128 ? $q : null;
        // A code that counts now is kept for this browser a few minutes: signing the agreement and marking may outlast it.
        $scanned = $qr === null ? null : $this->centerOf($qr, null, CarbonImmutable::now());

        if ($scanned !== null) {
            $request->session()->put(self::SCAN_KEY, ['q' => $qr, 'center' => $scanned->id, 'at' => CarbonImmutable::now()->getTimestamp()]);
        }

        $page = Inertia::render('attendance/punch', [
            'company' => $this->companies->current()->tradeName,
            'qr' => $qr,
            // When the code was read, at the clock of its center: «Escaneó a las 09:00, tiene 3 minutos».
            'scannedAt' => $scanned === null ? null : CarbonImmutable::now($this->timezones->forCenter($scanned->id))->format('H:i'),
            // The person this browser knows, who marked here or entered the portal in it: their name and next step, so an
            // installed app opens on what they do now. Who taps may still be someone else: the position is always asked when
            // marking (and dropped by the server when the verified person does not need it), and the signature names who marks.
            'person' => $greeted === null ? null : ['name' => $greeted->name, 'next' => PunchDay::of($greeted->id, $timezone)['next']],
            // What the step of that person rests on (spec 4): a break since the start, more than 60 minutes left, a return. Its
            // marks and minutes only to the person of the session: a phone that only remembers the name greets, it shows no hours.
            // The center of that person, beside the date: where they mark.
            'center' => $greeted === null ? null : $this->workCenters->findActive($greeted->workCenterId)?->name,
            'today' => $greeted === null ? null : PunchDay::progress($greeted->id, $timezone, $session?->employeeId === $greeted->id),
            // The agreement the person of the session has not accepted, to read and sign before the steps (spec 4), when they have a
            // key to sign it with: the one AgreementController would begin, so none while someone else marked here last. A phone
            // that only remembers the name gets it with a refusal, which opens the session.
            'agreement' => $this->agreementToSign($session, $person, $agreements, $agreement),
            // Marcar is the portal's Inicio: the bar, with the person's tools and what waits in them, for the person of the session
            // (even one it cannot greet, a hire not yet placed); a phone that greets someone else (who marked here, the name it
            // remembers) gets the bar's addresses alone.
            'frame' => match (true) {
                $session !== null && ($greeted === null || $greeted->id === $session->employeeId) => $frame->for($session),
                $greeted !== null => ['links' => $frame->links()],
                default => null,
            },
            // A phone that knows nobody identifies first with the entrance with the key (spec 4), and then reloads Marcar. The person
            // of a session is identified already, even one Marcar cannot greet (a hire not yet placed).
            'identify' => $greeted === null && $session === null ? ['optionsUrl' => route('worker.enter.options', $tenant), 'enterUrl' => route('worker.enter', $tenant)] : null,
            'optionsUrl' => route('attendance.device.punch.options', $tenant),
            'punchUrl' => route('attendance.device.punch.store', $tenant),
            'forgetUrl' => route('attendance.device.punch.forget', $tenant),
            // The company's address segment and where the phone swaps a ticket for a new batch (it keeps them to mark without a connection).
            'slug' => $tenant,
            'ticketsUrl' => route('attendance.device.tickets', $tenant),
            'deliverUrl' => route('attendance.device.punch.offline', $tenant),
            'weekUrl' => route('attendance.device.week.show', $tenant),
            // Where a person without a key here adds one: Cuenta, with a session (the start would lead back here); the entrance
            // without one. The first key comes only from RH's link.
            'enterUrl' => route($session === null ? 'worker.home' : 'worker.account', $tenant),
            'correctionOptionsUrl' => route('attendance.device.correction.options', $tenant),
            'correctionUrl' => route('attendance.device.correction.store', $tenant),
            'agreementOptionsUrl' => route('attendance.device.agreement.options', $tenant),
            'agreementUrl' => route('attendance.device.agreement.accept', $tenant),
            // A mark refused is asked of RH at the time of the center's clock, whatever the phone's zone.
            'timezone' => $timezone,
            // How they mark: a remote person is asked for no code nor zone (their position is dropped); null for nobody known.
            'mode' => $known === null ? null : ($this->schedule($known->id, $timezone)?->work_mode === WorkMode::Remote ? 'remote' : 'onsite'),
            // The marks that ask for the code: tapping one reads the screen's code first, and the key comes after. Nobody known: what the
            // rules of the center scanned say (criterio 4.1), or the company's policy without a code; the rest the server tells when marking.
            'qrTypes' => array_map(fn (MarkType $type): string => $type->value, $known === null ? MarkPolicyCheck::policyTypes($scanned === null ? CompanyPolicy::current() : CenterPolicy::for($scanned->id)) : MarkPolicyCheck::qrTypesOf($known, $timezone)),
            // The server's clock, in milliseconds: the page's clock follows it, not the phone's.
            'now' => CarbonImmutable::now()->getTimestampMs(),
        ]);

        return $page->toResponse($request);
    }

    /** «¿No es usted?»: this browser forgets who marked in it, at once: the portal's session closes and the phone forgets the name. */
    public function forget(Request $request): RedirectResponse
    {
        $this->signIn->close();
        PunchMemory::forgetEverybody($request->session());
        $request->session()->put(self::DECLINED_KEY, true);

        return back();
    }

    public function options(Request $request, WorkerSignatures $signatures): JsonResponse
    {
        return response()->json($signatures->options($request->session()->getId()))->header('Cache-Control', 'no-store, private');
    }

    public function store(MarkRequest $request, WorkerSignatures $signatures, RecordMark $record, AgreementStatus $agreements, CurrentAgreement $agreement): JsonResponse
    {
        $signed = $signatures->verify($request->session()->getId(), $request->credential());

        if ($signed === null) {
            // Ids only: never the credential, the address or the body.
            Log::warning('attendance.mark_unverified', ['tenant_id' => $this->tenant->id(), 'request_id' => Context::get('request_id')]);
            abort(404);
        }

        $person = $this->roster->find($signed->employeeId);
        abort_if($person === null || ! $person->active, 404);
        // The signature proved who it is: it opens their session, as entering with the key does (even if the mark is refused).
        $this->signIn->open($signed);
        // Whoever answers from here on (the mark, a refusal) hands the phone its tickets and context.
        AttachOfflineTickets::signedBy($person->id);
        $timezone = $this->timezones->forCenter($person->workCenterId);
        PunchMemory::remember($request->session(), $person->id);
        $request->session()->forget(self::DECLINED_KEY);

        $qr = $request->qr();
        $now = CarbonImmutable::now();
        $scan = $qr === null ? null : $this->scan($request, $qr, $now);
        $qrValid = $qr === null ? null : ($scan !== null ? $scan->id === $person->workCenterId : QrToken::verify($qr, $this->tenant->id(), $person->workCenterId, $now));
        // A code that is not of the person's center may be of another one of the company: a trip, not a lie (hallazgo 26).
        $other = $qr !== null && ! $qrValid ? $scan ?? $this->centerOf($qr, $person->workCenterId, $now) : null;
        $zones = AttendanceZone::query()->where('work_center_id', $person->workCenterId)->get()->all();
        // A center enabled for the person (criterio 4.2): by its code, or with no code by its zones, the base's first.
        $visits = PersonCenters::of($person->id, $person->workCenterId);
        $visit = $other !== null ? (in_array($other->id, $visits, true) ? $other->id : null) : ($qr === null ? self::visitedZone($visits, $zones, $request->position()) : null);
        $away = $visit === null ? $other : null;
        // How they work today, by the schedule in effect today at their center.
        $schedule = $this->schedule($person->id, $timezone);

        try {
            // The agreement first: a person who has not accepted it is not sent to fix the code or the position for nothing. It
            // is signed apart, with its own acta (AgreementController), never with the mark.
            if (! $agreements->accepted($person->id)) {
                throw new MarkRejected('agreement_not_accepted');
            }

            $context = match (true) {
                $away !== null => MarkPolicyCheck::away($schedule, CenterPolicy::for($person->workCenterId), $away->id, $request->position(), $signed->credentialId),
                $visit !== null => self::visiting($visit, $this->decide($person, $visit, $schedule, $qr !== null ? true : null, false, AttendanceZone::query()->where('work_center_id', $visit)->get()->all(), $request->position(), $signed->credentialId, $request->type())),
                default => $this->decide($person, $person->workCenterId, $schedule, $qrValid, $qr !== null && $qrValid === false && QrToken::expired($qr, $this->tenant->id(), $person->workCenterId, $now), $zones, $request->position(), $signed->credentialId, $request->type()),
            };
            // A start after a day closed with its end asks why the person came back (criterio 5.2), only once the mark would
            // be taken; any other mark drops the reason.
            $return = $request->type() === MarkType::Start && ReturnToWork::applies($person->id, $now, $timezone);
            $reason = $request->returnReason();

            if ($return && $reason === null) {
                throw new MarkRejected('return_reason_required');
            }

            $record->handle($person->id, $request->type(), $return ? $context->withReturnReason($reason) : $context);
        } catch (MarkRejected|InvalidMarkSequence $rejected) {
            Log::info('attendance.mark_rejected', ['employee_id' => $person->id, 'key_id' => $signed->credentialId, 'type' => $request->type()->value, 'reason' => $rejected->reason]);

            // Who signed and what they may do: never the steps of whoever marked before on this browser.
            $current = $rejected->reason === 'agreement_not_accepted' ? $agreement->get() : null;

            return response()->json([
                'reason' => $rejected->reason,
                'name' => $person->name,
                'next' => PunchDay::of($person->id, $timezone)['next'],
                // What to read and sign, for the screen to show it.
                ...($current === null ? [] : ['agreement' => ['version' => $current->version, 'body' => AgreementSignableSource::text($current->body)]]),
                // Whose code it was, for the screen to send the person to the one of their center.
                ...($rejected->reason === 'qr_other_center' && $away !== null ? ['center' => $away->name] : []),
            ], 422);
        }

        $onsite = in_array($context->method, [MarkMethod::QrAndGeofence, MarkMethod::Qr, MarkMethod::Geofence], true);

        return response()->json([
            'name' => $person->name,
            ...PunchDay::of($person->id, $timezone),
            // For the screen now and the panel later: a mark in a field center (the person is not told: it is their mode), a
            // center with no zones, a mark taken with no position, or outside every zone.
            'flag' => match (true) {
                // Taken at another center of the company: flagged «fuera de su centro», never a lateness.
                $context->awayCenterId !== null => 'away_center',
                // At a center enabled for the person: «De visita», information only (criterio 4.2).
                $context->visitCenterId !== null => 'visit',
                in_array($context->method, [MarkMethod::Field, MarkMethod::FieldUnlocated], true) => 'field',
                ! $onsite => null,
                $zones === [] => 'center_without_zones',
                $context->latitude === null => 'no_location',
                $context->zoneId === null => 'outside_zone',
                default => null,
            },
            // How much the mark proves, for the person to read in words (never where it was taken).
            'evidence' => $context->method->evidence()->value,
        ]);
    }

    /** @return array{version: int, body: string}|null */
    private function agreementToSign(?WorkerIdentity $session, ?RosterEntry $remembered, AgreementStatus $agreements, CurrentAgreement $agreement): ?array
    {
        $signer = $session?->employeeId;

        if ($signer === null || ($remembered !== null && $remembered->id !== $signer)
            || ($this->credentials->countsByEmployee([$signer])[$signer]->active ?? 0) === 0 || $agreements->accepted($signer)) {
            return null;
        }

        $current = $agreement->get();

        return ['version' => $current->version, 'body' => AgreementSignableSource::text($current->body)];
    }

    /**
     * The person who marked in this browser in the last 10 minutes, while they are active and have a device in use;
     * forgotten otherwise.
     */
    private function remembered(Request $request): ?RosterEntry
    {
        $id = PunchMemory::employeeId($request->session());
        $person = $id === null ? null : $this->roster->find($id);

        if ($person === null || ! $person->active || ($this->credentials->countsByEmployee([$person->id])[$person->id]->active ?? 0) === 0) {
            PunchMemory::forget($request->session());

            return null;
        }

        return $person;
    }

    /**
     * The person whose portal session is open in this browser (WorkerSession forgets one who left), or else the one this phone
     * remembers (only their name and next step reach the page); null for none.
     */
    private function fromPortal(?WorkerIdentity $session): ?RosterEntry
    {
        $employeeId = $session->employeeId ?? $this->signIn->remembered();

        return $employeeId === null ? null : $this->roster->find($employeeId);
    }

    /**
     * How the policy takes the mark at `$centerId`, the person's own or one enabled for them, by its rules, zones, screens and
     * mode (criterios 4.1 and 4.2); a code of it that no longer counts is told apart.
     *
     * @param  array<array-key, AttendanceZone>  $zones  the zones of `$centerId`
     *
     * @throws MarkRejected
     */
    private function decide(RosterEntry $person, string $centerId, ?AttendanceSchedule $schedule, ?bool $qrValid, bool $expired, array $zones, ?Position $position, string $credentialId, MarkType $type): MarkContext
    {
        try {
            return MarkPolicyCheck::decide(
                $schedule,
                CenterPolicy::for($centerId),
                $person->trusted,
                $qrValid,
                $zones,
                $position,
                $credentialId,
                KioskDevice::inUseIn($centerId),
                AttendanceCenterMode::isField($centerId),
                $type,
            );
        } catch (MarkRejected $rejected) {
            throw $rejected->reason === 'qr_invalid' && $expired ? new MarkRejected('qr_expired') : $rejected;
        }
    }

    /**
     * A mark taken at `$centerId`, enabled for the person, is «De visita» there when it was taken on site or in the field; remote
     * work and trusted staff by the browser are where they always are.
     */
    private static function visiting(string $centerId, MarkContext $context): MarkContext
    {
        if (in_array($context->method, [MarkMethod::Remote, MarkMethod::TrustedBrowser], true)) {
            return $context;
        }

        return new MarkContext($context->method, $context->zoneId, $context->latitude, $context->longitude, $context->accuracy, $context->distance, $context->credentialId, visitCenterId: $centerId);
    }

    /**
     * With no code, the first center enabled for the person whose zones hold the position, accurately enough (criterio 4.2);
     * none while the base's own zones hold it, or with no position.
     *
     * @param  list<string>  $centerIds  the centers enabled for the person, in RH's order
     * @param  array<array-key, AttendanceZone>  $baseZones
     */
    private static function visitedZone(array $centerIds, array $baseZones, ?Position $position): ?string
    {
        if ($position === null || $centerIds === []) {
            return null;
        }

        $accuracy = CompanyPolicy::current()->max_accuracy_m;

        if (self::holds($baseZones, $position, $accuracy)) {
            return null;
        }

        $zones = AttendanceZone::query()->whereIn('work_center_id', $centerIds)->get()->groupBy('work_center_id');

        return array_find($centerIds, fn (string $id): bool => self::holds($zones->get($id)?->all() ?? [], $position, $accuracy));
    }

    /** @param  array<array-key, AttendanceZone>  $zones */
    private static function holds(array $zones, Position $position, int $accuracy): bool
    {
        if ($zones === []) {
            return false;
        }

        $reading = Geofence::evaluate($zones, $position->latitude, $position->longitude, $position->accuracyM, $accuracy);

        return $reading->inside && $reading->accuracyOk;
    }

    /** The center of the company in use, other than `$except`, whose code this is now; null for none. */
    private function centerOf(string $qr, ?string $except, CarbonImmutable $now): ?WorkCenterSummary
    {
        // ponytail: two HMACs per center of the company; fine for hundreds of centers, an index of codes past that.
        return array_find(
            $this->workCenters->all(),
            fn (WorkCenterSummary $center): bool => ! $center->archived && $center->id !== $except && QrToken::verify($qr, $this->tenant->id(), $center->id, $now),
        );
    }

    /** The center of `$qr` when this browser scanned it on opening the page within the minutes of config/attendance.php; null otherwise. */
    private function scan(Request $request, string $qr, CarbonImmutable $now): ?WorkCenterSummary
    {
        $scan = $request->session()->get(self::SCAN_KEY);
        $fresh = is_array($scan) && ($scan['q'] ?? null) === $qr && is_int($scan['at'] ?? null)
            && $now->getTimestamp() - $scan['at'] <= config()->integer('attendance.qr.scan_minutes') * 60;

        return $fresh ? array_find($this->workCenters->all(), fn (WorkCenterSummary $center): bool => $center->id === $scan['center']) : null;
    }

    /** The schedule in effect today, in the center's zone, of the person; null with none yet. */
    private function schedule(string $employeeId, string $timezone): ?AttendanceSchedule
    {
        return ScheduleTimeline::of([$employeeId])->on($employeeId, CarbonImmutable::now($timezone));
    }
}
