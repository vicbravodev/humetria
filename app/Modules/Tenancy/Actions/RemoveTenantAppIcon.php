<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Actions;

use App\Actions\RecordAudit;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/** Takes the icon off a company's app, which shows Humetría's again, and deletes its files. The background it picked stays. */
final readonly class RemoveTenantAppIcon
{
    public function __construct(private RecordAudit $audit) {}

    public function handle(Tenant $tenant): Tenant
    {
        $folder = $tenant->app_icon_path;
        $tenant->update(['app_icon_path' => null]);

        if ($folder !== null) {
            Storage::disk(config()->string('filesystems.tenant_logos'))->deleteDirectory($folder);
        }

        Log::info('tenant.app_icon_removed', ['tenant_id' => $tenant->id]);
        $this->audit->handle('tenant.app_icon_removed', $tenant);

        return $tenant;
    }
}
