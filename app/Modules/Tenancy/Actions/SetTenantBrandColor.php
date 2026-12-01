<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Actions;

use App\Actions\RecordAudit;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Support\Facades\Log;

/** Gives a company the accent of its own pages, or takes it off (null) so they go back to the accent of Humetría. */
final readonly class SetTenantBrandColor
{
    public function __construct(private RecordAudit $audit) {}

    public function handle(Tenant $tenant, ?string $color): Tenant
    {
        $from = $tenant->brand_color;
        $to = $color === null ? null : strtolower($color);

        // The console saves the accent with every logo: an accent that stays as it was is no change to record.
        if ($from === $to) {
            return $tenant;
        }

        $tenant->update(['brand_color' => $to]);

        Log::info('tenant.brand_color_updated', ['tenant_id' => $tenant->id]);
        $this->audit->handle('tenant.brand_color_updated', $tenant, ['from' => $from, 'to' => $tenant->brand_color]);

        return $tenant;
    }
}
