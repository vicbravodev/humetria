<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Support;

use App\Modules\Expenses\Models\ExpenseCategory;
use App\Modules\Expenses\Models\ExpenseProject;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * The catalogs of Gastos: the categories of expense, with the SAT prefixes that suggest each, and the projects or clients a
 * request may name. Those in use first, then the archived ones; the tabs count those in use.
 *
 * @phpstan-type CategoryRow array{id: string, name: string, satPrefixes: list<string>, archived: bool}
 * @phpstan-type ProjectRow array{id: string, name: string, archived: bool}
 */
final readonly class CatalogPages
{
    public const int PER_PAGE = 15;

    /** The tabs, the first is the default. */
    public const array TABS = ['categories', 'projects'];

    /**
     * @return array{tab: string, counts: array{categories: int, projects: int}, categories: LengthAwarePaginator<int, CategoryRow>, projects: LengthAwarePaginator<int, ProjectRow>}
     */
    public function show(string $tab): array
    {
        return [
            'tab' => in_array($tab, self::TABS, true) ? $tab : self::TABS[0],
            'counts' => [
                'categories' => ExpenseCategory::query()->whereNull('archived_at')->count(),
                'projects' => ExpenseProject::query()->whereNull('archived_at')->count(),
            ],
            'categories' => ExpenseCategory::query()->orderByRaw('archived_at is not null')->orderBy('name')->orderBy('id')
                ->paginate(self::PER_PAGE, pageName: 'categories')->withQueryString()
                ->through(fn (ExpenseCategory $category): array => [
                    'id' => $category->id, 'name' => $category->name, 'satPrefixes' => $category->sat_prefixes, 'archived' => $category->archived_at !== null,
                ]),
            'projects' => ExpenseProject::query()->orderByRaw('archived_at is not null')->orderBy('name')->orderBy('id')
                ->paginate(self::PER_PAGE, pageName: 'projects')->withQueryString()
                ->through(fn (ExpenseProject $project): array => ['id' => $project->id, 'name' => $project->name, 'archived' => $project->archived_at !== null]),
        ];
    }
}
