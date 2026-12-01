<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Support;

use App\Actions\RecordAudit;
use App\Modules\Tenancy\Contracts\CompanyTerm;
use App\Modules\Tenancy\Models\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

final readonly class TenantTerm implements CompanyTerm
{
    public function __construct(private RecordAudit $recordAudit) {}

    public function extendTo(string $tenantId, CarbonImmutable $until): bool
    {
        return DB::transaction(function () use ($tenantId, $until): bool {
            $tenant = Tenant::query()->whereKey($tenantId)->lockForUpdate()->first();

            if ($tenant === null || ($tenant->active_until !== null && $tenant->active_until->greaterThanOrEqualTo($until))) {
                return false;
            }

            $tenant->update(['active_until' => $until]);

            $context = ['active_until' => $until->toIso8601String()];
            Log::info('tenant.term_extended', ['tenant_id' => $tenant->id, ...$context]);
            $this->recordAudit->handle('tenant.term_extended', $tenant, $context);

            return true;
        });
    }
}
