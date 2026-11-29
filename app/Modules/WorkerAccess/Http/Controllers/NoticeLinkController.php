<?php

declare(strict_types=1);

namespace App\Modules\WorkerAccess\Http\Controllers;

use App\Modules\Tenancy\Contracts\Companies;
use App\Modules\WorkerAccess\Models\PortalCode;
use Illuminate\Http\RedirectResponse;

/**
 * `m/{code}`, the address of the button of a WhatsApp notice: sends the person to that page of their company's portal, which asks
 * for the key or the session as always. The code is no credential. An unknown one is a plain 404.
 */
final readonly class NoticeLinkController
{
    public function __construct(private Companies $companies) {}

    public function __invoke(string $code): RedirectResponse
    {
        $portalCode = PortalCode::findInAnyCompany($code) ?? abort(404);

        return redirect()->route($portalCode->route_name, $this->companies->enter($portalCode->tenant_id)->slug);
    }
}
