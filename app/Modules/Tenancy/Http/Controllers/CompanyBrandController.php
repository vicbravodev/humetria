<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Tenancy\Actions\RemoveTenantAppIcon;
use App\Modules\Tenancy\Actions\RemoveTenantLogo;
use App\Modules\Tenancy\Actions\SendReplyToConfirmation;
use App\Modules\Tenancy\Actions\SetCompanyMailIdentity;
use App\Modules\Tenancy\Actions\SetTenantAppIcon;
use App\Modules\Tenancy\Actions\SetTenantAppShortName;
use App\Modules\Tenancy\Actions\SetTenantBrandColor;
use App\Modules\Tenancy\Actions\SetTenantLogo;
use App\Modules\Tenancy\Data\BrandPalette;
use App\Modules\Tenancy\Data\CompanyAppIcon;
use App\Modules\Tenancy\Data\CompanySummary;
use App\Modules\Tenancy\Http\Requests\UpdateCompanyAppRequest;
use App\Modules\Tenancy\Http\Requests\UpdateCompanyBrandColorRequest;
use App\Modules\Tenancy\Http\Requests\UpdateCompanyLogosRequest;
use App\Modules\Tenancy\Http\Requests\UpdateCompanyMailRequest;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;

/**
 * «Configuración › Marca» (the owner's): the logo and the accent the company's pages, surveys, reports and emails wear. The
 * same actions as the superadmin's console (TenantLogoController); each card saves on its own.
 */
final class CompanyBrandController extends Controller
{
    public function edit(Tenant $tenant): Response
    {
        Gate::authorize('manage-members');

        $disk = Storage::disk(config()->string('filesystems.tenant_logos'));

        return Inertia::render('tenancy/brand', [
            'logo' => $tenant->logo_path === null ? null : $disk->url($tenant->logo_path),
            'darkLogo' => $tenant->logo_dark_path === null ? null : $disk->url($tenant->logo_dark_path),
            'color' => $tenant->brand_color,
            'accent' => $tenant->brand_color === null ? null : BrandPalette::readings($tenant->brand_color),
            'appIcon' => $tenant->app_icon_path === null ? null : CompanyAppIcon::in($tenant->app_icon_path, $disk),
            'iconBackground' => $tenant->app_icon_background ?? '#ffffff',
            'shortName' => $tenant->app_short_name,
            'shortNameDefault' => CompanySummary::shortNameOf($tenant->trade_name),
            'senderName' => $tenant->mail_sender_name,
            'replyTo' => $tenant->reply_to,
            'replyToConfirmed' => $tenant->reply_to_confirmed_at !== null,
        ]);
    }

    public function logos(UpdateCompanyLogosRequest $request, Tenant $tenant, SetTenantLogo $setLogo): RedirectResponse
    {
        if (($logo = $request->logoPath()) !== null) {
            $setLogo->handle($tenant, $logo);
        }

        if (($dark = $request->darkLogoPath()) !== null) {
            $setLogo->handle($tenant, $dark, dark: true);
        }

        return $this->saved($tenant, 'Logo guardado.');
    }

    public function destroyLogo(Tenant $tenant, RemoveTenantLogo $removeLogo): RedirectResponse
    {
        Gate::authorize('manage-members');

        $removeLogo->handle($tenant);

        return $this->saved($tenant, 'Logo quitado.');
    }

    public function destroyDarkLogo(Tenant $tenant, RemoveTenantLogo $removeLogo): RedirectResponse
    {
        Gate::authorize('manage-members');

        $removeLogo->handle($tenant, onlyDark: true);

        return $this->saved($tenant, 'Logo para modo oscuro quitado.');
    }

    public function color(UpdateCompanyBrandColorRequest $request, Tenant $tenant, SetTenantBrandColor $setColor): RedirectResponse
    {
        $setColor->handle($tenant, $request->color());

        return $this->saved($tenant, 'Color guardado.');
    }

    public function app(UpdateCompanyAppRequest $request, Tenant $tenant, SetTenantAppIcon $setIcon, SetTenantAppShortName $setShortName): RedirectResponse
    {
        $setIcon->handle($tenant, $request->iconPath(), $request->background());
        $setShortName->handle($tenant, $request->shortName());

        return $this->saved($tenant, 'App guardada.');
    }

    public function destroyAppIcon(Tenant $tenant, RemoveTenantAppIcon $removeIcon): RedirectResponse
    {
        Gate::authorize('manage-members');

        $removeIcon->handle($tenant);

        return $this->saved($tenant, 'Ícono quitado.');
    }

    public function mail(UpdateCompanyMailRequest $request, Tenant $tenant, SetCompanyMailIdentity $setIdentity): RedirectResponse
    {
        $sent = $setIdentity->handle($tenant, $request->senderName(), $request->replyTo());

        return $this->saved($tenant, $sent ? 'Correo guardado. Te mandamos un enlace para confirmar la dirección de respuesta.' : 'Correo guardado.');
    }

    public function resendReplyTo(Tenant $tenant, SendReplyToConfirmation $sendConfirmation): RedirectResponse
    {
        Gate::authorize('manage-members');

        if ($tenant->reply_to === null || $tenant->reply_to_confirmed_at !== null) {
            return back()->withErrors(['reply_to' => 'No hay una dirección esperando confirmación.']);
        }

        $sendConfirmation->handle($tenant);

        return $this->saved($tenant, 'Te mandamos el enlace otra vez.');
    }

    private function saved(Tenant $tenant, string $message): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return redirect()->route('tenant.brand.edit', $tenant);
    }
}
