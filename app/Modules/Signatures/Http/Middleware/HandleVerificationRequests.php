<?php

declare(strict_types=1);

namespace App\Modules\Signatures\Http\Middleware;

use App\Modules\Tenancy\Contracts\CompanyBranding;
use Closure;
use Illuminate\Http\Request;
use Inertia\Middleware;
use Symfony\Component\HttpFoundation\Response;

/**
 * Inertia for the public page of an acta: no user and no session, so it shares the app's name and the brand of the company
 * whose acta the code opened, nothing else. Nothing is kept (no-store) and nothing is sent along (no referrer: the code is in
 * the address); SecurityHeaders keeps a header the response already carries.
 */
final class HandleVerificationRequests extends Middleware
{
    protected $rootView = 'app';

    /**
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return [
            'name' => config('app.name'),
            'brand' => fn (): ?array => resolve(CompanyBranding::class)->current()?->withoutApp(),
        ];
    }

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $response = parent::handle($request, $next);
        $response->headers->set('Cache-Control', 'no-store, private');
        $response->headers->set('Referrer-Policy', 'no-referrer');

        return $response;
    }
}
