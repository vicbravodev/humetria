<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Support;

use App\Modules\Expenses\Enums\LineStatus;
use App\Modules\Expenses\Enums\PaidWith;
use App\Modules\Expenses\Enums\SatStatus;
use App\Support\Mxn;
use Illuminate\Database\Query\JoinClause;

/**
 * The lines of the dashboard as a spreadsheet opens them: UTF-8 with a BOM (Excel reads the accents), commas, LF, a header
 * in Spanish and one row per actual line spent in the period, the latest first, with the same filters as the page. Amounts
 * as the form shows them («1234.50»), and how each was paid (C-27). Free text (names, categories, projects) cannot run as a formula: a cell that starts
 * with =, +, -, @, a tab or a carriage return gets a single quote first (OWASP, CSV injection). The description of a line
 * is never in it.
 */
final readonly class DashboardCsv
{
    public const array HEADER = ['Fecha', 'Persona', 'Centro de trabajo', 'Área', 'Categoría', 'Proyecto', 'Monto (MXN)', 'Estado', 'Aceptado (MXN)', 'Forma de pago', 'Deducible', 'Excede la política', 'Por qué se pasó', 'SAT', 'Solicitud']; // @pest-mutate-ignore: RemoveArrayItem

    private const array STATUS = ['pending' => 'Por revisar', 'accepted' => 'Aceptado', 'rejected' => 'Rechazado']; // @pest-mutate-ignore: RemoveArrayItem

    private const array SAT = ['pending' => 'Consultando al SAT', 'valid' => 'Vigente en el SAT', 'cancelled' => 'Cancelada en el SAT', 'not_found' => 'No está en el SAT', 'unavailable' => 'El SAT no respondió']; // @pest-mutate-ignore: RemoveArrayItem

    public function __construct(private DashboardPages $pages) {}

    /**
     * Writes the whole file to `$out`, row by row as they are read.
     *
     * @param  array{filters: DashboardFilters, askers: array<string, \App\Modules\Organization\Data\RosterEntry>, people: list<string>|null, centers: array<string, string>, categories: array<string, string>, projects: array<string, string>}  $scope
     * @param  resource  $out
     * @return int the rows written, the header aside
     */
    public function write(array $scope, $out): int
    {
        fwrite($out, "\u{FEFF}".self::line(self::HEADER));
        $count = 0;
        $rows = $this->pages->lines($scope['filters'], $scope['people'])
            ->join('expense_requests', fn (JoinClause $join) => $join->on('expense_requests.id', '=', 'expense_lines.request_id')->on('expense_requests.tenant_id', '=', 'expense_lines.tenant_id'))
            ->orderByDesc('expense_lines.spent_on')->orderBy('expense_lines.id')
            ->toBase()
            ->select('expense_lines.spent_on', 'expense_lines.category_id', 'expense_lines.amount_cents', 'expense_lines.accepted_cents', 'expense_lines.status', 'expense_lines.paid_with', 'expense_lines.deductible', 'expense_lines.exceeds_policy', 'expense_lines.overrun_reason', 'expense_lines.sat_status', 'expense_lines.request_id', 'expense_requests.employee_id', 'expense_requests.project_id')
            ->cursor();

        foreach ($rows as $row) {
            $person = $scope['askers'][self::text($row->employee_id)] ?? null;
            fwrite($out, self::line([
                self::text($row->spent_on),
                $person->name ?? '',
                $scope['centers'][$person->workCenterId ?? ''] ?? '',
                $person->areaName ?? '',
                $scope['categories'][self::text($row->category_id)] ?? '',
                $scope['projects'][self::text($row->project_id)] ?? '',
                Mxn::plain(is_int($row->amount_cents) ? $row->amount_cents : 0),
                self::STATUS[LineStatus::from(self::text($row->status))->value],
                // What counts of it once accepted: all of it, or the cap it was accepted up to.
                $row->status === LineStatus::Accepted->value ? Mxn::plain(is_int($row->accepted_cents) ? $row->accepted_cents : (is_int($row->amount_cents) ? $row->amount_cents : 0)) : '',
                PaidWith::from(self::text($row->paid_with))->forAccounting(),
                $row->deductible === true ? 'Sí' : 'No',
                $row->exceeds_policy === true ? 'Sí' : 'No',
                self::text($row->overrun_reason),
                $row->sat_status === null ? '' : self::SAT[SatStatus::from(self::text($row->sat_status))->value],
                self::text($row->request_id),
            ]));
            $count++;
        }

        return $count;
    }

    private static function text(mixed $value): string
    {
        return is_string($value) ? $value : '';
    }

    /**
     * A row of a CSV of Gastos, each cell kept from running as a formula.
     *
     * @param  list<string>  $cells
     */
    public static function line(array $cells): string
    {
        return implode(',', array_map(self::cell(...), $cells))."\n";
    }

    private static function cell(string $value): string
    {
        $value = in_array(substr($value, 0, 1), ['=', '+', '-', '@', "\t", "\r"], true) ? "'".$value : $value;

        return strpbrk($value, ",\"\t\r\n") === false ? $value : '"'.str_replace('"', '""', $value).'"';
    }
}
