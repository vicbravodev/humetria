<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Http\Controllers;

use App\Modules\Attendance\Http\Middleware\AttachOfflineTickets;
use App\Modules\Attendance\Http\Requests\ConfirmRequest;
use App\Modules\Attendance\Http\Requests\DisputeRequest;
use App\Modules\Attendance\Http\Requests\WeekRequest;
use App\Modules\Attendance\Support\MyRecord;
use App\Modules\Attendance\Support\PendingSignatures;
use App\Modules\Attendance\Support\PersonWeek;
use App\Modules\Attendance\Support\PunchMemory;
use App\Modules\Attendance\Support\WeekPeriod;
use App\Modules\Attendance\Support\WeekSignableSource;
use App\Modules\Organization\Contracts\Roster;
use App\Modules\Organization\Data\RosterEntry;
use App\Modules\Signatures\Contracts\DocumentSignatures;
use App\Modules\Signatures\Data\SignableDocument;
use App\Modules\Signatures\Data\Signer;
use App\Modules\Tenancy\Contracts\Companies;
use App\Modules\Tenancy\Contracts\CurrentTenant;
use App\Modules\Tenancy\Contracts\Timezones;
use App\Modules\WorkerAccess\Contracts\PortalFrame;
use App\Modules\WorkerAccess\Contracts\WorkerSession;
use App\Modules\WorkerAccess\Contracts\WorkerSignatures;
use App\Modules\WorkerAccess\Contracts\WorkerSignIn;
use App\Modules\WorkerAccess\Data\SignedBy;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/**
 * «Mi semana» (criterios 5.2 and 8.1): a person sees one of their weeks and confirms or disputes it from their linked
 * device, with no account. With a session opened with their key (WorkerSignIn) the page brings their week with no signature;
 * with none, or one opened with a link, it shows nothing until a key signs, and each read takes a signature of its own (a fresh
 * challenge of this browser's session, good once, for the week only: a challenge given to mark does not serve here). Each
 * confirmation and each dispute leaves its acta (spec «Firma por documento» §8): begun for who read the week here, its challenge
 * the acta's hash, completed with their key. The signature alone names the person; a reading's verified signature opens their
 * session by key, as entering with the key does. A signature that does not verify, of a revoked device, of a person who left or
 * of another company gets the same 404, as in Marcar.
 * An answer carries the digest of the week read; when the week changed since, it is refused with the week as it is now.
 */
final readonly class WeekController
{
    /** The actas of answers begun in this session and not completed (PendingSignatures). */
    private const string PENDING = 'attendance.week.pending';

    /** The answer each pending acta was begun with, by pending id: to say why a signed one kept nothing. */
    private const string ANSWERS = 'attendance.week.answers';

    public function __construct(private Roster $roster, private Companies $companies, private CurrentTenant $tenant, private Timezones $timezones, private WorkerSignIn $signIn, private WorkerSession $session) {}

    /**
     * With a session opened with the person's key, their week comes with the page, read with no signature, and who read it is kept
     * to begin its answer, as a signed reading does; with none, or one opened with a link, `week` is null and the page asks for it.
     * With the week, nothing keeps the answer (no-store), as with a signed reading.
     */
    public function show(Request $request, PortalFrame $frame, string $tenant, ?string $start = null): SymfonyResponse
    {
        $date = $start === null ? null : self::period($start);
        $person = $this->signIn->withKey();
        $session = $this->session->current();

        $page = Inertia::render('attendance/week', [
            'company' => $this->companies->current()->tradeName,
            'start' => $start,
            'week' => $person === null ? null : $this->remembered($request, $person->employeeId, $date, $tenant),
            // The company's segment and where the phone delivers its queue: the page counts the person's marks that wait (it
            // does not let them confirm the week with any) and delivers them as it opens.
            'slug' => $tenant,
            'deliverUrl' => route('attendance.device.punch.offline', $tenant),
            'optionsUrl' => route('attendance.device.week.options', $tenant),
            'weekUrl' => route('attendance.device.week.read', $tenant),
            'punchUrl' => route('attendance.device.punch.show', $tenant),
            // «Mi registro»: where the person downloads their record, and each period in the zone of the company.
            'record' => ['url' => route('attendance.device.week.record', $tenant), 'periods' => MyRecord::choices(CarbonImmutable::now($this->timezones->forTenant()))],
            'correctionOptionsUrl' => route('attendance.device.correction.options', $tenant),
            'correctionUrl' => route('attendance.device.correction.store', $tenant),
            // The portal's bar: with the person's tools for the person of the session, its addresses alone for a phone that
            // remembers them, none for a phone that knows nobody.
            'frame' => $session !== null ? $frame->for($session) : ($this->signIn->remembered() === null ? null : ['links' => $frame->links()]),
        ])->toResponse($request);

        if ($person !== null) {
            $page->headers->set('Cache-Control', 'no-store, private');
        }

        return $page;
    }

    public function options(Request $request, WorkerSignatures $signatures): JsonResponse
    {
        return response()->json($signatures->options(self::context($request)))->header('Cache-Control', 'no-store, private');
    }

    public function read(WeekRequest $request, WorkerSignatures $signatures, string $tenant): JsonResponse
    {
        $signed = $this->verified($request, $signatures, $request->credential());
        // The key proved who reads: it opens their session, as entering with it does.
        $this->signIn->open($signed);

        // Who read it may answer it in the next minutes: its acta is begun for them, and only their key completes it.
        // None asked for: the last week that is over, the one to answer. Only this week's answer may be begun from here.
        return response()->json($this->remembered($request, $signed->employeeId, $request->start(), $tenant))->header('Cache-Control', 'no-store, private');
    }

    /**
     * The week of `$employeeId` holding `$week` (the last one over with none), keeping in this browser who read it and which.
     *
     * @return array<string, mixed>
     */
    private function remembered(Request $request, string $employeeId, ?CarbonImmutable $week, string $tenant): array
    {
        [$person, $period] = $this->periodOf($employeeId, $week);
        PunchMemory::rememberWeek($request->session(), $person->id, $period->start()->toDateString());

        return PersonWeek::of($person->id, $person->name, $period, $tenant);
    }

    /** Without a signature, begins the acta of the confirmation; with the key's, completes the one this browser began. */
    public function confirm(ConfirmRequest $request, WeekSignableSource $source, DocumentSignatures $signatures, string $tenant, string $start): JsonResponse
    {
        $week = self::period($start);

        return $request->completes()
            ? $this->complete($request, $source, $signatures, $request->pendingId(), $request->credential(), $week, $tenant)
            : $this->begin($request, $source, $signatures, ['answer' => 'confirm', 'digest' => $request->digest()], $week, $tenant);
    }

    /** Without a signature, begins the acta of the dispute with its reason; with the key's, completes the one this browser began. */
    public function dispute(DisputeRequest $request, WeekSignableSource $source, DocumentSignatures $signatures, string $tenant, string $start): JsonResponse
    {
        $week = self::period($start);

        return $request->completes()
            ? $this->complete($request, $source, $signatures, $request->pendingId(), $request->credential(), $week, $tenant)
            : $this->begin($request, $source, $signatures, ['answer' => 'dispute', 'reason' => $request->reason(), 'digest' => $request->digest()], $week, $tenant);
    }

    /**
     * The acta of an answer, begun for the person who read their week here with their key in the last minutes (PunchMemory),
     * without a stroke: its options, whose challenge is the acta's hash. A week the person may not answer that way is refused
     * as before, with the week as it is now when it changed or has days without cover; a confirmation given before gives the
     * week back. Nobody remembered here: 404.
     *
     * @param  array<string, scalar>  $answer
     */
    private function begin(Request $request, WeekSignableSource $source, DocumentSignatures $signatures, array $answer, CarbonImmutable $week, string $tenant): JsonResponse
    {
        // Who holds a session opened with their key stays the reader of the week they last read for as long as it lasts.
        $withKey = $this->signIn->withKey()?->employeeId;
        $employeeId = $withKey ?? PunchMemory::employeeId($request->session(), PunchMemory::WEEK) ?? abort(404);
        // Somebody else entered in this browser since (with a link too): what the reader saw is not theirs to answer.
        $current = $this->session->current();
        abort_if($current !== null && $current->employeeId !== $employeeId, 404);
        $person = $this->roster->find($employeeId) ?? abort(404);
        $monday = WeekPeriod::ofDate($week, $this->timezones->forCenter($person->workCenterId))->start()->toDateString();
        // Only the week read here with the key: any other week shows nothing of itself.
        abort_unless(PunchMemory::readerOf($request->session(), $monday, $withKey) === $employeeId, 404);
        $document = $source->find(WeekSignableSource::KIND, $monday, Signer::person($employeeId), $answer);

        if ($document === null) {
            $reason = $source->refusalOf($employeeId, $monday, $answer) ?? abort(404);

            return $this->refused($reason, $employeeId, $week, $tenant);
        }

        $pending = $signatures->beginWithWorkerKey($document, $employeeId, null);
        PendingSignatures::keep($request->session(), self::PENDING, $pending->id, $employeeId);
        PendingSignatures::keep($request->session(), self::ANSWERS, $pending->id, json_encode([$monday, $answer], JSON_THROW_ON_ERROR));

        return response()->json(['pending' => $pending->id, 'options' => $pending->options])->header('Cache-Control', 'no-store, private');
    }

    /**
     * Completes the acta this browser began with the key of the person it was begun for: the answer goes through ConfirmWeek or
     * DisputeWeek, and the week comes back answered. A key of anybody else, or a pending id this browser did not begin: 404. A
     * week that changed in between keeps nothing and is refused with the week as it is now.
     *
     * @param  array<mixed>  $credential
     */
    private function complete(Request $request, WeekSignableSource $source, DocumentSignatures $signatures, string $pendingId, array $credential, CarbonImmutable $week, string $tenant): JsonResponse
    {
        $employeeId = PendingSignatures::claim($request->session(), self::PENDING, $pendingId) ?? abort(404);
        $begun = json_decode(PendingSignatures::claim($request->session(), self::ANSWERS, $pendingId) ?? 'null', true);
        // The week the acta was begun for, not whichever the completion names.
        $week = is_array($begun) && is_string($begun[0] ?? null) ? self::period($begun[0]) : $week;
        $signer = Signer::person($employeeId);
        $result = $signatures->complete($pendingId, $credential, fn (string $id, SignableDocument $frozen): bool => $source->signed($frozen, $signer, $id));

        if ($result->status === 'unverified') {
            // Ids only: never the credential, the address or the body.
            Log::warning('attendance.week_unverified', ['tenant_id' => $this->tenant->id(), 'request_id' => Context::get('request_id')]);
            abort(404);
        }

        // The key proved the person: their tickets come with the answer.
        AttachOfflineTickets::signedBy($employeeId);

        return $result->status === 'signed' ? $this->week($employeeId, $week, $tenant) : $this->refused($source->refusal() ?? self::refusalOf($source, $employeeId, $begun) ?? 'week_changed', $employeeId, $week, $tenant);
    }

    /**
     * @param  array<mixed>  $credential
     */
    private function verified(Request $request, WorkerSignatures $signatures, array $credential): SignedBy
    {
        $signed = $signatures->verify(self::context($request), $credential);

        if ($signed === null) {
            // Ids only: never the credential, the address or the body.
            Log::warning('attendance.week_unverified', ['tenant_id' => $this->tenant->id(), 'request_id' => Context::get('request_id')]);
            abort(404);
        }

        // Whoever signed gets new tickets with the answer (a 404 after this still carries none).
        AttachOfflineTickets::signedBy($signed->employeeId);

        return $signed;
    }

    /** @param  CarbonImmutable|null  $week  a date of the week, in the person's zone; null for the last one that is over */
    private function week(string $employeeId, ?CarbonImmutable $week, string $tenant): JsonResponse
    {
        return response()->json($this->view($employeeId, $week, $tenant))->header('Cache-Control', 'no-store, private');
    }

    /** Why the answer was refused; a week that changed since it was read, or that has days without cover, goes back as it is now. */
    /** A confirmation given before gives the week back as it is; any other reason refuses the answer. */
    private function refused(string $reason, string $employeeId, CarbonImmutable $week, string $tenant): JsonResponse
    {
        return $reason === 'already_confirmed' ? $this->week($employeeId, $week, $tenant) : $this->rejected($reason, $employeeId, $week, $tenant);
    }

    /** Why the answer `$begun` (its Monday and answer, as begun) may not be given now, when the acta was not even reached. */
    private static function refusalOf(WeekSignableSource $source, string $employeeId, mixed $begun): ?string
    {
        if (! is_array($begun) || ! is_string($begun[0] ?? null) || ! is_array($begun[1] ?? null)) {
            return null;
        }

        return $source->refusalOf($employeeId, $begun[0], array_filter($begun[1], fn (mixed $value, mixed $key): bool => is_string($key) && is_scalar($value), ARRAY_FILTER_USE_BOTH));
    }

    private function rejected(string $reason, string $employeeId, ?CarbonImmutable $week, string $tenant): JsonResponse
    {
        $body = ['reason' => $reason, ...(in_array($reason, ['week_changed', 'uncovered_days'], true) ? ['week' => $this->view($employeeId, $week, $tenant)] : [])];

        return response()->json($body, 422)->header('Cache-Control', 'no-store, private');
    }

    /**
     * @return array<string, mixed>
     */
    private function view(string $employeeId, ?CarbonImmutable $week, string $tenant): array
    {
        [$person, $period] = $this->periodOf($employeeId, $week);

        return PersonWeek::of($person->id, $person->name, $period, $tenant);
    }

    /**
     * The person and their week holding `$week`, read in the zone of their center; with none, the last week that is over.
     *
     * @return array{RosterEntry, WeekPeriod}
     */
    private function periodOf(string $employeeId, ?CarbonImmutable $week): array
    {
        $person = $this->roster->find($employeeId) ?? abort(404);
        $timezone = $this->timezones->forCenter($person->workCenterId);

        return [$person, $week === null ? WeekPeriod::containing(CarbonImmutable::now()->subWeek(), $timezone) : WeekPeriod::ofDate($week, $timezone)];
    }

    /** The week's challenges are apart from those to mark. */
    private static function context(Request $request): string
    {
        return 'week:'.$request->session()->getId();
    }

    /** The date in the URL (Y-m-d, by the route), a day of the week asked for; a date that does not exist is a 404. */
    private static function period(string $date): CarbonImmutable
    {
        [$year, $month, $day] = array_map(intval(...), explode('-', $date));
        abort_unless(checkdate($month, $day, $year), 404);

        return CarbonImmutable::create($year, $month, $day) ?? abort(404);
    }
}
