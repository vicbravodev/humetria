<?php

declare(strict_types=1);

namespace App\Modules\Onboarding\Http\Controllers;

use App\Modules\Onboarding\Actions\SaveRequirement;
use App\Modules\Onboarding\Http\Requests\RequirementRequest;
use App\Modules\Onboarding\Models\DocumentRequirement;
use App\Modules\Onboarding\Support\RequirementCatalog;
use App\Modules\Tenancy\Contracts\CurrentTenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * «Ajustes de ingreso»: the documents the company asks of every new person, read by whoever sees onboarding and changed by
 * whoever configures it. The first visit writes the usual ones.
 */
final readonly class SettingsController
{
    public function show(Request $request, CurrentTenant $tenant, RequirementCatalog $catalog): Response
    {
        $catalog->ensure($tenant->id());
        $search = $request->string('q')->trim()->limit(100, '')->toString();

        return Inertia::render('onboarding/settings', [
            'filters' => ['q' => $search],
            'requirements' => DocumentRequirement::query()
                ->matching(['name'], $search)
                ->orderByRaw('archived_at is not null')->orderBy('position')->orderBy('name')
                ->paginate(25, ['id', 'name', 'required', 'archived_at'])->withQueryString()
                ->through(fn (DocumentRequirement $requirement): array => ['id' => $requirement->id, 'name' => $requirement->name, 'required' => $requirement->required, 'active' => $requirement->archived_at === null]),
            'canManage' => Gate::allows('manage-onboarding-settings'),
        ]);
    }

    public function store(RequirementRequest $request, SaveRequirement $save): RedirectResponse
    {
        $save->handle(null, $request->name(), $request->isRequired(), $request->active(), $request->userId());
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Documento agregado. Se pide en los expedientes que se abran desde hoy.']);

        return back();
    }

    public function update(RequirementRequest $request, SaveRequirement $save): RedirectResponse
    {
        $save->handle($request->requirement(), $request->name(), $request->isRequired(), $request->active(), $request->userId());
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Documento guardado. Los expedientes ya abiertos no cambian.']);

        return back();
    }
}
