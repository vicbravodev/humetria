<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Tenancy\Http\Requests\ToolSettingsRequest;
use App\Modules\Tenancy\Models\Tenant;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The «Ajustes» of one tool, the last entry of its submenu: the way into the settings pages that tool keeps where it is
 * used. The page draws them from what every page already shares (the modules and the permissions); nothing of the tool
 * is read here.
 */
final class ToolSettingsController extends Controller
{
    public function __invoke(ToolSettingsRequest $request, Tenant $tenant): Response
    {
        return Inertia::render('tenancy/tool-settings', ['tool' => $request->tool()]);
    }
}
