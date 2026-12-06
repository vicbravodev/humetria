<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Jobs;

use App\Modules\Attendance\Actions\SyncOvertimeDays;
use App\Modules\Attendance\Models\AttendanceMark;
use App\Modules\Tenancy\Contracts\Companies;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Brings the days with overtime of some people of a company up to their marks (SyncOvertimeDays), in pieces a try always
 * finishes: at most 50 people and 12 weeks per job, which queues the next 12 weeks once its own are done. Without people it
 * is everyone who marked since `from` (leavers included: their center is read later, OvertimeRules), split into jobs of 50;
 * without `from`, from each group's first mark. Safe to retry: syncing twice leaves the same rows.
 */
final class SyncOvertime implements ShouldQueueAfterCommit
{
    use Queueable;

    public const int PEOPLE = 50; // @pest-mutate-ignore: DecrementInteger,IncrementInteger

    private const int WEEKS = 12; // @pest-mutate-ignore: DecrementInteger,IncrementInteger

    public int $tries = 3; // @pest-mutate-ignore: DecrementInteger,IncrementInteger

    /** @var list<int> */
    public array $backoff = [60, 300]; // @pest-mutate-ignore: DecrementInteger,IncrementInteger,RemoveArrayItem

    /** Below the queue's retry_after of 90 s: a try never runs twice at once. */
    public int $timeout = 50; // @pest-mutate-ignore: DecrementInteger,IncrementInteger

    /**
     * @param  list<string>|null  $employeeIds  null: everyone of the company who marked
     * @param  string|null  $from  Y-m-d, any day of the first week; null: the first mark's
     */
    public function __construct(public readonly string $tenantId, public readonly ?array $employeeIds = null, public readonly ?string $from = null) {}

    public function handle(Companies $companies, SyncOvertimeDays $sync): void
    {
        if ($companies->enter($this->tenantId)->stopped('attendance')) {
            return;
        }

        if ($this->employeeIds === null) {
            foreach (array_chunk(self::marked($this->from), self::PEOPLE) as $people) {
                self::dispatch($this->tenantId, $people, $this->from);
            }

            return;
        }

        $first = $this->from ?? self::firstMark($this->employeeIds);

        if ($first === null) {
            return;
        }

        $monday = CarbonImmutable::parse($first)->startOfWeek(CarbonInterface::MONDAY);
        $next = $monday->addWeeks(self::WEEKS);
        $sync->handle($this->employeeIds, $monday, $next->subDay()->min(CarbonImmutable::now()));

        if ($next->isPast()) {
            self::dispatch($this->tenantId, $this->employeeIds, $next->toDateString());
        }
    }

    /**
     * Who marked since `$from` (the day before it: a night in their zone may start then), or ever; leavers included.
     *
     * @return list<string>
     */
    private static function marked(?string $from): array
    {
        return array_values(AttendanceMark::query()
            ->when($from, fn ($query, string $from) => $query->where('marked_at', '>=', CarbonImmutable::parse($from)->subDay()))
            ->distinct()->orderBy('employee_id')->get(['employee_id'])
            ->map(fn (AttendanceMark $mark): string => $mark->employee_id)->all());
    }

    /**
     * The day before the people's first mark (Y-m-d), for a night in their zone; null when they never marked.
     *
     * @param  list<string>  $employeeIds
     */
    private static function firstMark(array $employeeIds): ?string
    {
        $first = AttendanceMark::query()->whereIn('employee_id', $employeeIds)->whereNotNull('marked_at')->orderBy('marked_at')->first(['marked_at']);

        return $first?->marked_at?->subDay()->toDateString();
    }
}
