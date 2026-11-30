<?php

declare(strict_types=1);

namespace App\Modules\Complaints\Http\Middleware;

use App\Modules\Tenancy\Contracts\CompanyBranding;
use App\Modules\Tenancy\Data\CompanyBrand;
use Illuminate\Http\Request;
use Inertia\Middleware;

/**
 * Inertia for the public pages of the channel: it knows no user, no company switcher and no session, so it shares the app's
 * name and the brand of the company whose channel the code opened (its logo and accent: the company's, nothing of the person),
 * nothing else. (The panel's HandleInertiaRequests reads the signed-in person and the cookies.)
 */
final class HandlePublicChannelRequests extends Middleware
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
