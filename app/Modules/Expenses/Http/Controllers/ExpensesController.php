<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Http\Controllers;

use App\Actions\RecordAudit;
use App\Http\Controllers\Controller;
use App\Modules\Expenses\Models\ExpenseRequest;
use App\Modules\Expenses\Support\DashboardCsv;
use App\Modules\Expenses\Support\DashboardFilters;
use App\Modules\Expenses\Support\DashboardPages;
use App\Modules\Organization\Contracts\Roster;
use App\Modules\Organization\Data\RosterEntry;
use App\Modules\Organization\Data\RosterQuery;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** RH's dashboard of Gastos: what was spent in a period, summed, grouped and line by line, narrowed by whoever looks. */
final class ExpensesController extends Controller
{
    /** At most this many people found for the filter by person. */
    public const int PEOPLE_LIMIT = 20;

    public function index(Request $request, DashboardPages $pages): Response
    {
        return Inertia::render('expenses/index', [...$pages->show(DashboardFilters::read($request->query->all())), 'canManage' => Gate::allows('manage-expenses')]);
    }

    /**
     * The lines of the dashboard as a CSV, with its filters: audited before the first row (so a download cut off halfway is
     * on the trail), with the filters by id; the rows go to the log at the end. Only whoever manages Gastos exports.
     */
    public function export(Request $request, DashboardPages $pages, DashboardCsv $csv, RecordAudit $audit): StreamedResponse
    {
        Gate::authorize('manage-expenses');
        $scope = $pages->scope(DashboardFilters::read($request->query->all()));
        $filters = $scope['filters'];
        $metadata = [
            'from' => $filters->from->toDateString(),
            'to' => $filters->to->toDateString(),
            'work_center_id' => $filters->centerId,
            'area_id' => $filters->areaId,
            'employee_id' => $filters->personId,
            'category_id' => $filters->categoryId,
            'project_id' => $filters->projectId,
        ];

        return response()->streamDownload(function () use ($csv, $audit, $scope, $metadata): void {
            ignore_user_abort(true);
            $audit->handle('expenses.exported', null, $metadata);
            $out = fopen('php://output', 'wb');

            if ($out !== false) {
                $rows = $csv->write($scope, $out);
                fclose($out);
                Log::info('expenses.exported', [...$metadata, 'rows' => $rows]);
            }
        }, "gastos-{$metadata['from']}-{$metadata['to']}.csv", ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'no-store']);
    }

    /**
     * The people who asked for expenses whose name or number has what was typed, deactivated ones included (their expenses
     * stay): for the filter by person of whoever views expenses, who never lists the rest of the roster.
     *
     * @return list<array{value: string, label: string}>
     */
    public function people(Request $request, Roster $roster): array
    {
        $search = $request->string('q')->trim()->limit(100, '')->toString();
        $askers = array_values(array_filter(ExpenseRequest::query()->distinct()->pluck('employee_id')->all(), is_string(...)));

        return array_values(array_map(fn (RosterEntry $person): array => ['value' => $person->id, 'label' => $person->name], $roster->page(new RosterQuery(employeeIds: $askers, search: $search), self::PEOPLE_LIMIT)->items()));
    }
}
