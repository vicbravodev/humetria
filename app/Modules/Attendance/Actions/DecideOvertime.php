<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Actions;

use App\Actions\RecordAudit;
use App\Modules\Attendance\Data\OvertimeOutcome;
use App\Modules\Attendance\Enums\OvertimeStatus;
use App\Modules\Attendance\Enums\OvertimeVerdict;
use App\Modules\Attendance\Events\OvertimeNotAuthorized;
use App\Modules\Attendance\Exceptions\OvertimeChanged;
use App\Modules\Attendance\Exceptions\OwnRecordRefused;
use App\Modules\Attendance\Models\OvertimeDay;
use App\Modules\Attendance\Models\OvertimeDecision;
use App\Modules\Attendance\Support\MarkLock;
use App\Modules\Attendance\Support\OvertimeRules;
use App\Modules\Attendance\Support\OvertimeStates;
use App\Modules\Attendance\Support\OvertimeWeeks;
use App\Modules\Attendance\Support\OwnRecord;
use App\Modules\Organization\Contracts\Roster;
use App\Modules\Tenancy\Contracts\CurrentTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;

/**
 * RH authorizes, or not, days with overtime (criterio 2.10): the whole day, with a reason, as an insertion in
 * `attendance_overtime_decisions` that keeps the minutes decided. Each day in its own transaction, under the lock of the
 * person's marks: never one's own (OwnRecord), and counted again live; a day whose minutes are not those RH read (or that
 * has no overtime left) is not decided and its week is synced. One whose base center does not ask it counts as changed too.
 * To the log and the audit trail: employee, date, decision and minutes, never the reason. One event per person whose days
 * pass to not authorized, once their days are committed (also if a later day fails).
 */
final readonly class DecideOvertime
{
    public const int MIN_REASON = 3; // @pest-mutate-ignore: DecrementInteger,IncrementInteger

    public function __construct(private CurrentTenant $tenant, private Roster $roster, private OwnRecord $own, private RecordAudit $audit, private SyncOvertimeDays $sync) {}

    /**
     * @param  list<array{employee_id: string, date: string, minutes: int}>  $days  the minutes RH read of each day
     *
     * @throws ModelNotFoundException a person not of the company: nothing is decided
     */
    public function handle(array $days, OvertimeVerdict $verdict, string $reason, int $userId): OvertimeOutcome
    {
        $reason = trim($reason);

        if (mb_strlen($reason) < self::MIN_REASON) {
            throw new InvalidArgumentException('A decision on overtime needs a reason.');
        }

        $ids = array_values(array_unique(array_column($days, 'employee_id')));

        if (count($this->roster->findMany($ids)) !== count($ids)) {
            throw new ModelNotFoundException('A person is not of the company.');
        }

        $requiring = OvertimeRules::requiring($ids);
        $tally = ['decided' => 0, 'own' => 0, 'changed' => 0];
        $refused = [];

        try {
            foreach ($days as $day) {
                // Their base center does not ask it: nothing of theirs is shown to decide.
                if (! in_array($day['employee_id'], $requiring, true)) {
                    $tally['changed']++;

                    continue;
                }

                try {
                    [$decision, $was] = DB::transaction(fn (): array => $this->decide($day, $verdict, $reason, $userId));
                    $tally['decided']++;

                    if ($verdict === OvertimeVerdict::NotAuthorized && $was !== OvertimeStatus::NotAuthorized) {
                        $refused[$day['employee_id']] = $decision->id;
                    }
                } catch (OwnRecordRefused) {
                    $tally['own']++;
                } catch (OvertimeChanged) {
                    $tally['changed']++;
                    $date = CarbonImmutable::parse($day['date']);
                    $this->sync->handle([$day['employee_id']], $date, $date);
                }
            }
        } finally {
            // Also when a later day fails: the days already committed are not authorized, and deciding them again sends nothing.
            foreach ($refused as $employeeId => $decisionId) {
                event(new OvertimeNotAuthorized($employeeId, $decisionId));
            }
        }

        return new OvertimeOutcome($tally['decided'], $tally['own'], $tally['changed']);
    }

    /**
     * @param  array{employee_id: string, date: string, minutes: int}  $day
     * @return array{OvertimeDecision, OvertimeStatus} the decision, and where the day stood before it
     *
     * @throws OwnRecordRefused
     * @throws OvertimeChanged
     */
    private function decide(array $day, OvertimeVerdict $verdict, string $reason, int $userId): array
    {
        ['employee_id' => $employeeId, 'date' => $date, 'minutes' => $minutes] = $day;
        MarkLock::of($employeeId);
        $this->own->check($userId, $employeeId, 'decide_overtime');
        $at = CarbonImmutable::parse($date);
        $live = OvertimeStates::of(OvertimeWeeks::of([$employeeId], $at, $at))[$employeeId][$date] ?? null;

        if ($live === null || $live['minutes'] !== $minutes) {
            throw new OvertimeChanged;
        }

        $tenantId = $this->tenant->id();
        $decision = OvertimeDecision::query()->create([
            'tenant_id' => $tenantId, 'employee_id' => $employeeId, 'date' => $date, 'minutes' => $minutes,
            'decision' => $verdict, 'reason' => $reason, 'decided_by' => $userId,
        ]);
        OvertimeDay::query()->updateOrCreate(['employee_id' => $employeeId, 'date' => $date], ['tenant_id' => $tenantId, 'minutes' => $minutes, 'status' => $verdict->status()]);
        $record = ['employee_id' => $employeeId, 'date' => $date, 'decision' => $verdict->value, 'minutes' => $minutes];
        $this->audit->handle('attendance.overtime_decided', $decision, $record);
        Log::info('attendance.overtime_decided', $record);

        return [$decision, $live['status']];
    }
}
