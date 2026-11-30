<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Tenancy\Actions\ListUserTenants;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Support\ReachableCompanies;
use App\Modules\Tenancy\Support\StartRoute;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/** Where /admin leads: the console for the superadmin, the company's panel for a person with one, a list otherwise. */
final class HomeController extends Controller
{
    public function __invoke(#[CurrentUser] User $user, ListUserTenants $listUserTenants, StartRoute $startRoute, ReachableCompanies $reachable): RedirectResponse|Response
    {
        if ($user->isStaff()) {
            return redirect()->route('companies.index');
        }

        $companies = $listUserTenants->handle($user->id, only: $reachable->only($user->id));

        if ($companies->total() === 1) {
            $company = $companies->getCollection()->sole();

            // The first page the person may open, never one that would answer 403.
            return redirect()->route($startRoute->for($user, $company), $company);
        }

        return Inertia::render('tenancy/companies', [
            'companies' => $companies->through(fn (Tenant $company): array => [
                'slug' => $company->slug,
                'trade_name' => $company->trade_name,
                'status' => $company->status()->value,
                'status_label' => $company->status()->label(),
                'blocked' => $company->status()->blocksPanel(),
                'read_only' => $company->status()->isReadOnly(),
            ]),
        ]);
    }
}
