<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Actions;

use App\Actions\RecordAudit;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Support\Facades\Log;

/** Gives a company's app the name under its icon (up to 12 characters), or with null goes back to its trade name cut to 12. */
final readonly class SetTenantAppShortName
{
    public function __construct(private RecordAudit $audit) {}

    public function handle(Tenant $tenant, ?string $name): Tenant
    {
        $from = $tenant->app_short_name;

        if ($from === $name) {
            return $tenant;
        }

        $tenant->update(['app_short_name' => $name]);

        Log::info('tenant.app_short_name_updated', ['tenant_id' => $tenant->id]);
        $this->audit->handle('tenant.app_short_name_updated', $tenant, ['from' => $from, 'to' => $name]);

        return $tenant;
    }
}
