<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Tenancy\Actions\SetEmployerRegistration;
use App\Modules\Tenancy\Http\Requests\EmployerRegistrationRequest;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Support\LegalDataPage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * «Datos legales» (Configuración): how the company is named in the record of the working day it hands the authority
 * (Disposiciones de la STPS, Cuarta II): its legal name and RFC, which only Humetría changes, and its employer registration
 * with the IMSS, which its centers use unless they have their own.
 */
final class LegalDataController extends Controller
{
    public function edit(Tenant $tenant, LegalDataPage $page): Response
    {
        Gate::authorize('manage-organization');

        return Inertia::render('tenancy/legal', $page->props($tenant));
    }

    public function update(EmployerRegistrationRequest $request, Tenant $tenant, SetEmployerRegistration $setEmployerRegistration): RedirectResponse
    {
        $setEmployerRegistration->handle($tenant, $request->registration());
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Registro patronal guardado.']);

        return redirect()->route('tenant.legal.edit', $tenant);
    }
}
