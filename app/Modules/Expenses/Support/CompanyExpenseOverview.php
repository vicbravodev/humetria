<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Support;

use App\Modules\Expenses\Contracts\ExpenseOverview;
use App\Modules\Expenses\Data\ExpenseSnapshot;
use App\Modules\Expenses\Enums\LineStatus;
use App\Modules\Expenses\Enums\RequestKind;
use App\Modules\Expenses\Enums\RequestStatus;
use App\Modules\Expenses\Models\ExpenseCategory;
use App\Modules\Expenses\Models\ExpenseRequest;

/**
 * Gastos for Humi with the dashboard's own sums (the advances today, the lines of this month) and one count of the
 * requests by status and kind, as the tabs of the requests count them.
 */
final readonly class CompanyExpenseOverview implements ExpenseOverview
{
    public function __construct(private DashboardPages $pages) {}

    public function snapshot(): ExpenseSnapshot
    {
        $month = DashboardFilters::read([]);
        $lines = $this->pages->lineTotals($month, null);
        $advances = $this->pages->advanceTotals($month, null);
        $counts = [];

        foreach (ExpenseRequest::query()->toBase()->select('status', 'kind')->selectRaw('count(*) as total')->groupBy('status', 'kind')->get() as $row) {
            $counts[self::text($row->status)][self::text($row->kind)] = is_int($row->total) ? $row->total : 0;
        }

        $count = fn (RequestStatus $status, ?RequestKind $kind = null): int => $kind === null ? array_sum($counts[$status->value] ?? []) : $counts[$status->value][$kind->value] ?? 0;

        return new ExpenseSnapshot(
            $count(RequestStatus::AwaitingManager),
            $count(RequestStatus::AwaitingAccounting),
            $count(RequestStatus::InReview),
            $count(RequestStatus::Approved, RequestKind::Reimbursement),
            $advances['returnCount'],
            $advances['returnCents'],
            $advances['overdueCount'],
            $advances['overdueCents'],
            $lines['provenCents'],
            $this->byCategory($month),
            $lines['cfdiCancelled'],
            $lines['cfdiNotFound'],
        );
    }

    /** @return list<array{category: string, cents: int}> */
    private function byCategory(DashboardFilters $month): array
    {
        $sums = $this->pages->lines($month, null)->where('status', LineStatus::Accepted)->toBase()
            ->select('category_id')->selectRaw('sum(amount_cents)::bigint as cents')->groupBy('category_id')->pluck('cents', 'category_id');
        if ($sums->isEmpty()) {
            return [];
        }

        $names = ExpenseCategory::query()->whereKey($sums->keys()->all())->pluck('name', 'id');
        $rows = $sums->map(fn (mixed $cents, string $id): array => ['category' => self::text($names->get($id)), 'cents' => is_int($cents) ? $cents : 0])->values()->all();
        usort($rows, fn (array $a, array $b): int => [$b['cents'], $a['category']] <=> [$a['cents'], $b['category']]);

        return $rows;
    }

    private static function text(mixed $value): string
    {
        return is_string($value) ? $value : '';
    }
}
