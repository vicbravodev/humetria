<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Actions;

use App\Modules\Attendance\Data\CorrectionChange;
use App\Modules\Attendance\Enums\CorrectionStatus;
use App\Modules\Attendance\Exceptions\CorrectionRejected;
use App\Modules\Attendance\Models\AttendanceMark;
use App\Modules\Attendance\Models\CorrectionRequest;
use App\Modules\Attendance\Support\CorrectedSequence;
use App\Modules\Attendance\Support\CorrectionDay;
use App\Modules\Attendance\Support\EffectiveMarks;
use App\Modules\Organization\Contracts\Roster;
use App\Modules\Tenancy\Contracts\CurrentTenant;
use App\Modules\Tenancy\Contracts\Timezones;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;

/**
 * A person asks RH to correct their record (criterio 5.4, the design's Correcciones) from their verified device, as many
 * changes of a day as they need at once: each a mark of theirs that is wrong (one of their effective marks, of the same
 * type) or one they forgot (no mark), one request each. No time proposed is in the future nor older than 35 days, and it is
 * kept in UTC. Nothing is taken unless the marks of those days would follow one another with all of it made, counting what
 * already waits on them. The reason is plain text of 10 to 500 characters. A mark has one pending request at a time, and a
 * person ten. The reason stays in the row, never in the log.
 */
final readonly class RequestCorrection
{
    public const int MIN_REASON = 10; // @pest-mutate-ignore: DecrementInteger,IncrementInteger

    public const int MAX_REASON = 500; // @pest-mutate-ignore: DecrementInteger,IncrementInteger

    /** Plain text: no control characters (line breaks and tabs are fine). */
    public const string CONTROL_CHARACTERS = '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/';

    public const int MAX_PENDING = 10; // @pest-mutate-ignore: DecrementInteger,IncrementInteger

    public const int MAX_AGE_DAYS = 35; // @pest-mutate-ignore: DecrementInteger,IncrementInteger

    public function __construct(private CurrentTenant $tenant, private Roster $roster, private Timezones $timezones) {}

    /**
     * @param  list<CorrectionChange>  $changes
     * @return list<CorrectionRequest> one for each change, in their order
     *
     * @throws CorrectionRejected
     */
    public function handle(string $employeeId, array $changes, string $reason, ?string $credentialId = null): array
    {
        $reason = trim($reason);
        $person = $this->roster->find($employeeId);

        if (mb_strlen($reason) < self::MIN_REASON || $person === null || ! $person->active || $changes === []) {
            throw new InvalidArgumentException('Only an active person of the company asks, for a change, with a reason.');
        }

        if (mb_strlen($reason) > self::MAX_REASON || preg_match(self::CONTROL_CHARACTERS, $reason) === 1) {
            throw new CorrectionRejected('reason_invalid');
        }

        foreach ($changes as $change) {
            self::ensureInTime($change->at);
        }

        $zone = $this->timezones->forCenter($person->workCenterId);
        $requests = DB::transaction(function () use ($person, $changes, $reason, $credentialId, $zone): array {
            // Two requests at once must not both pass the counts.
            DB::select('select pg_advisory_xact_lock(hashtext(?))', ["attendance_corrections:{$person->id}"]);
            $days = $this->daysThatFit($person->id, $changes, $zone);

            return array_map(fn (CorrectionChange $change, string $day): CorrectionRequest => CorrectionRequest::query()->create([
                'tenant_id' => $this->tenant->id(),
                'employee_id' => $person->id,
                'mark_id' => $change->markId,
                'type' => $change->type,
                'proposed_at' => $change->at->utc(),
                'day' => $day,
                'reason' => $reason,
                'credential_id' => $credentialId,
            ]), $changes, $days);
        });

        foreach ($requests as $request) {
            Log::info('attendance.correction_requested', ['request_id' => $request->id, 'employee_id' => $person->id, 'mark_id' => $request->mark_id]);
        }

        return $requests;
    }

    /**
     * @throws CorrectionRejected
     */
    private static function ensureInTime(CarbonImmutable $at): void
    {
        if ($at->isFuture()) {
            throw new CorrectionRejected('future_time');
        }

        if ($at->lessThan(CarbonImmutable::now()->subDays(self::MAX_AGE_DAYS))) {
            throw new CorrectionRejected('too_old');
        }
    }

    /**
     * The day of each change, once the person may ask them all and the days they touch stay in order with what already waits
     * on them (all of it or nothing).
     *
     * @param  non-empty-list<CorrectionChange>  $changes
     * @return list<string> Y-m-d, in the order of the changes
     *
     * @throws CorrectionRejected
     */
    private function daysThatFit(string $employeeId, array $changes, string $zone): array
    {
        $waiting = CorrectionRequest::query()->where('employee_id', $employeeId)->where('status', CorrectionStatus::Pending)->get();
        $taken = array_map(fn (CorrectionRequest $request): ?string => $request->mark_id, array_values($waiting->all()));
        $originals = $this->named($employeeId, [...array_map(fn (CorrectionChange $change): ?string => $change->markId, $changes), ...$taken]);

        foreach ($changes as $change) {
            $this->ensureCanAsk($change, $originals, $taken);
            $taken[] = $change->markId;
        }

        if ($waiting->count() + count($changes) > self::MAX_PENDING) {
            throw new CorrectionRejected('too_many_pending');
        }

        // What waits on a mark already replaced can no longer be made: it takes no place in the day.
        $standing = array_values($waiting->filter(fn (CorrectionRequest $request): bool => $request->mark_id === null || isset($originals[$request->mark_id]))->all());
        $held = array_map(fn (CorrectionRequest $request): CorrectionChange => new CorrectionChange($request->mark_id, $request->type, $request->proposed_at), $standing);
        $days = array_slice(CorrectionDay::of($employeeId, [...$changes, ...$held], $originals, $zone), 0, count($changes));

        foreach ($standing as $place => $request) {
            if (! in_array($request->dayDate(), $days, true)) {
                unset($held[$place]);
            }
        }

        if (CorrectedSequence::misfit($employeeId, [...$changes, ...array_values($held)]) !== null) {
            throw new CorrectionRejected('sequence_invalid');
        }

        return $days;
    }

    /**
     * @param  array<array-key, string|null>  $ids
     * @return array<string, AttendanceMark> the person's effective marks among them, by id
     */
    private function named(string $employeeId, array $ids): array
    {
        $ids = array_values(array_filter($ids));
        $marks = [];

        foreach ($ids === [] ? [] : EffectiveMarks::of($employeeId)->whereKey($ids)->get() as $mark) {
            $marks[$mark->id] = $mark;
        }

        return $marks;
    }

    /**
     * @param  array<string, AttendanceMark>  $originals  the person's effective marks named, by id
     * @param  array<array-key, string|null>  $taken  the marks that already wait for a change
     *
     * @throws CorrectionRejected
     */
    private function ensureCanAsk(CorrectionChange $change, array $originals, array $taken): void
    {
        if ($change->markId === null) {
            return;
        }

        $mark = $originals[$change->markId] ?? throw new CorrectionRejected('mark_not_found');

        if ($mark->type !== $change->type) {
            throw new CorrectionRejected('type_mismatch');
        }

        if (in_array($change->markId, $taken, true)) {
            throw new CorrectionRejected('already_requested');
        }
    }
}
