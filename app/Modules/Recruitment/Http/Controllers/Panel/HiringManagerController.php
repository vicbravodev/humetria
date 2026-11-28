<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Http\Controllers\Panel;

use App\Modules\Organization\Contracts\Roster;
use App\Modules\Organization\Data\RosterEntry;
use App\Modules\Organization\Data\RosterQuery;
use App\Modules\Recruitment\Actions\DisableHiringManager;
use App\Modules\Recruitment\Actions\EnableHiringManager;
use App\Modules\Recruitment\Http\Requests\HiringManagerRequest;
use App\Modules\Recruitment\Models\HiringManager;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

/**
 * «Jefes que contratan», a tab of the settings: whoever configures recruitment marks a person, or takes the mark away. A
 * person of another company, or one without the mark, is a 404.
 */
final readonly class HiringManagerController
{
    public const int EMPLOYEES = 20;

    public function store(HiringManagerRequest $request, EnableHiringManager $enable): RedirectResponse
    {
        $enable->handle($request->employeeId(), $request->userId());
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Listo: ya ve «Contratación» en su portal.']);

        return back();
    }

    public function destroy(Request $request, mixed $tenant, string $employee, DisableHiringManager $disable): RedirectResponse
    {
        Gate::authorize('manage-recruitment-settings');
        $disable->handle(HiringManager::query()->where('employee_id', $employee)->firstOrFail(), $request->user()->id ?? abort(403));
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Le quitamos la marca. Sus vacantes lo conservan como jefe que contrata hasta que las edites.']);

        return back();
    }

    /**
     * The active people of the company by name, a few at a time, who do not have the mark yet: the name only.
     *
     * @return list<array{value: string, label: string}>
     */
    public function employees(Request $request, Roster $roster): array
    {
        Gate::authorize('manage-recruitment-settings');
        $page = $roster->page(new RosterQuery(search: $request->string('q')->trim()->limit(100, '')->toString(), activeOnly: true), self::EMPLOYEES)->items();
        $marked = HiringManager::query()->whereIn('employee_id', array_map(fn (RosterEntry $entry): string => $entry->id, $page))->pluck('employee_id')->all();

        // ponytail: the marked ones are left out of a page of 20, so a page may come shorter; fine for a search box.
        return array_values(array_map(
            fn (RosterEntry $entry): array => ['value' => $entry->id, 'label' => $entry->name],
            array_filter($page, fn (RosterEntry $entry): bool => ! in_array($entry->id, $marked, true)),
        ));
    }
}
