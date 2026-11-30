<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * «Configuración › Por herramienta»: the way into the settings each tool keeps where it is used. The page draws the tools
 * the company has from what every page already shares (its modules and its permissions); nothing of a tool is read here.
 */
final class SettingsToolsController extends Controller
{
    public function __invoke(Tenant $tenant): Response
    {
        Gate::authorize('manage-members');

        return Inertia::render('tenancy/settings-tools');
    }
}
