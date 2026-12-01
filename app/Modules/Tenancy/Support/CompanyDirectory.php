<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Support;

use App\Modules\Tenancy\Contracts\Companies;
use App\Modules\Tenancy\Contracts\CompanyModules;
use App\Modules\Tenancy\Data\CompanyAppIcon;
use App\Modules\Tenancy\Data\CompanyLogo;
use App\Modules\Tenancy\Data\CompanySummary;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;

final readonly class CompanyDirectory implements Companies
{
    public function __construct(private TenantContext $tenantContext, private CompanyModules $modules, private ModuleStates $states) {}

    public function enter(string $tenantId): CompanySummary
    {
        $tenant = Str::isUuid($tenantId) ? Tenant::query()->find($tenantId) : null;

        if ($tenant === null) {
            throw new InvalidArgumentException("No company [{$tenantId}].");
        }

        $this->tenantContext->set($tenant);
        // Entering is where a job or a portal asks what the company has: it reads it as it is now.
        $this->states->prime($tenant);

        return $this->summary($tenant);
    }

    public function enterBySlug(string $slug): ?CompanySummary
    {
        $tenant = Tenant::query()->where('slug', $slug)->first();

        if ($tenant === null || $tenant->status()->isBlocked()) {
            return null;
        }

        $this->tenantContext->set($tenant);
        $this->states->prime($tenant);

        return $this->summary($tenant);
    }

    public function current(): CompanySummary
    {
        $tenant = Tenant::query()->findOrFail($this->tenantContext->id());
        $this->states->prime($tenant);

        return $this->summary($tenant);
    }

    public function contact(): ?string
    {
        return Tenant::query()->findOrFail($this->tenantContext->id())->ownerMembership()->with('user:id,email')->first()?->user?->email;
    }

    private function summary(Tenant $tenant): CompanySummary
    {
        return self::summaryOf($tenant, $this->modules->restrictedTo($tenant->id));
    }

    /**
     * The company as other modules and emails show it, with the modules that limit it when they are known.
     *
     * @param  list<string>|null  $modules
     */
    public static function summaryOf(Tenant $tenant, ?array $modules = null): CompanySummary
    {
        $logo = $tenant->logo_path === null ? null : new CompanyLogo(
            Storage::disk(config()->string('filesystems.tenant_logos'))->url($tenant->logo_path),
            (int) $tenant->logo_width,
            (int) $tenant->logo_height,
        );

        return new CompanySummary($tenant->id, $tenant->trade_name, $tenant->slug, $tenant->status()->isBlocked(), $logo, $tenant->type, $tenant->status()->isReadOnly(), $modules, $tenant->brand_color, self::darkLogoOf($tenant), $tenant->app_icon_path === null ? null : CompanyAppIcon::in($tenant->app_icon_path, Storage::disk(config()->string('filesystems.tenant_logos'))), $tenant->app_short_name, $tenant->mail_sender_name, $tenant->reply_to_confirmed_at === null ? null : $tenant->reply_to, $tenant->reply_to !== null && $tenant->reply_to_confirmed_at === null);
    }

    private static function darkLogoOf(Tenant $tenant): ?CompanyLogo
    {
        return $tenant->logo_dark_path === null ? null : new CompanyLogo(
            Storage::disk(config()->string('filesystems.tenant_logos'))->url($tenant->logo_dark_path),
            (int) $tenant->logo_dark_width,
            (int) $tenant->logo_dark_height,
        );
    }
}
