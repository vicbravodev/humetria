<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Expenses\Support\DashboardFilters;
use App\Modules\Expenses\Support\DashboardPages;
use App\Modules\Organization\Contracts\Roster;
use App\Modules\Organization\Data\RosterEntry;
use App\Modules\Organization\Data\RosterQuery;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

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
     * The people of the company whose name or number has what was typed, deactivated ones included (their expenses stay):
     * for the filter by person of whoever views expenses.
     *
     * @return list<array{value: string, label: string}>
     */
    public function people(Request $request, Roster $roster): array
    {
        $search = $request->string('q')->trim()->limit(100, '')->toString();

        return array_values(array_map(fn (RosterEntry $person): array => ['value' => $person->id, 'label' => $person->name], $roster->page(new RosterQuery(search: $search), self::PEOPLE_LIMIT)->items()));
    }
}
