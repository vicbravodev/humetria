<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Support;

use App\Modules\Expenses\Contracts\ExpenseOverview;
use App\Modules\Expenses\Data\ExpenseSnapshot;
use App\Modules\Expenses\Enums\RequestKind;
use App\Modules\Expenses\Enums\RequestStatus;
use App\Modules\Expenses\Models\ExpenseCategory;
use App\Modules\Expenses\Models\ExpenseLine;
use App\Modules\Expenses\Models\ExpenseRequest;
use App\Modules\Expenses\Models\ExpenseReversal;
use Carbon\CarbonImmutable;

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
            ...$this->invoices($month, $lines['provenCount'] > 0),
            monthCompanyCardCents: $lines['cardCents'],
            monthCompanyWalletCents: $lines['walletCents'],
        );
    }

    public function undoneThisMonth(): int
    {
        return ExpenseReversal::query()->where('undone_at', '>=', CarbonImmutable::now(config()->string('app.display_timezone'))->startOfMonth()->utc())->count();
    }

    /**
     * The invoices accepted this month, with the IVA they break down (16 and 8 %), what they withheld (federal and local)
     * and their lodging tax, each invoice whole, as its CFDI says it: never prorated for what its line claims of it. Read
     * only when something was proven this month.
     *
     * @return array{int, int, int, int}
     */
    private function invoices(DashboardFilters $month, bool $proven): array
    {
        // ponytail: every invoice of the month is read to add its taxes; one with thousands a month would keep them in columns.
        $taxes = [];

        foreach ($proven ? $this->pages->proven($month, null)->whereNotNull('cfdi')->get(['id', 'cfdi']) : [] as $line) {
            $invoice = $line->breakdown();

            if ($invoice !== null) {
                $taxes[] = InvoiceTaxes::of($invoice);
            }
        }

        $sum = fn (callable $of): int => array_sum(array_map($of, $taxes));

        return [
            count($taxes),
            $sum(fn (InvoiceTaxes $tax): int => $tax->iva16 + $tax->iva8),
            $sum(fn (InvoiceTaxes $tax): int => $tax->isrWithheld + $tax->ivaWithheld + $tax->iepsWithheld + $tax->localWithheld),
            $sum(fn (InvoiceTaxes $tax): int => $tax->lodging),
        ];
    }

    /** @return list<array{category: string, cents: int}> */
    private function byCategory(DashboardFilters $month): array
    {
        $sums = $this->pages->proven($month, null)->toBase()
            ->select('category_id')->selectRaw('sum('.ExpenseLine::RECOGNIZED.')::bigint as cents')->groupBy('category_id')->pluck('cents', 'category_id');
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
