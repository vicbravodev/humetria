<?php

declare(strict_types=1);

namespace App\Http\Responses;

use Illuminate\Http\Request;
use Inertia\Inertia;
use Laravel\Fortify\Http\Responses\LogoutResponse as FortifyLogoutResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * Signing out also forgets the key of the browser's history (HandleInertiaRequests encrypts the panel's pages): «Atrás»
 * then asks the server again and finds the login, not the panel as it was. The flag goes in the session Fortify just
 * started anew, for the next page.
 */
final class LogoutResponse extends FortifyLogoutResponse
{
    /**
     * @param  Request  $request
     */
    public function toResponse($request): Response
    {
        Inertia::clearHistory();

        return parent::toResponse($request);
    }
}
