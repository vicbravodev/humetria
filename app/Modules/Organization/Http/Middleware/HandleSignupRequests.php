<?php

declare(strict_types=1);

namespace App\Modules\Organization\Http\Middleware;

use App\Modules\Tenancy\Contracts\CompanyBranding;
use Illuminate\Http\Request;
use Inertia\Middleware;

/**
 * Inertia for the public signup form: it knows no user, no company switcher and no session, so it shares the app's name
 * and the brand of the company whose link the token opened (its logo and accent), nothing else. A token that opened no
 * link shows no company's brand, not even of one that may not be used.
 */
final class HandleSignupRequests extends Middleware
{
    /** Set on the request once the token opened a link of a company that may be used. */
    public const string OPENED = 'signup_link_opened';

    protected $rootView = 'app';

    /**
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return [
            'name' => config('app.name'),
            'brand' => fn (): ?array => $request->attributes->get(self::OPENED) === true ? resolve(CompanyBranding::class)->current()?->withoutApp() : null,
        ];
    }
}
