<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Http\Middleware;

use App\Modules\Tenancy\Contracts\CompanyBranding;
use App\Modules\Tenancy\Data\CompanyBrand;
use Illuminate\Http\Request;
use Inertia\Middleware;

/**
 * Inertia for the public careers pages: no user, no company switcher and no session, so it shares the app's name and the
 * brand of the company of the address (its logo and accent), nothing else.
 */
final class HandleCareersRequests extends Middleware
{
    protected $rootView = 'app';

    /**
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return [
            'name' => config('app.name'),
            'brand' => fn (): ?CompanyBrand => resolve(CompanyBranding::class)->current(),
        ];
    }
}
