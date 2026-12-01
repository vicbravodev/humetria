<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Actions;

use App\Actions\RecordAudit;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Support\Facades\Log;

/** Someone opened the link sent to a company's reply-to address and confirmed it: from now on its emails carry it. */
final readonly class ConfirmReplyTo
{
    public function __construct(private RecordAudit $audit) {}

    public function handle(Tenant $tenant): void
    {
        if ($tenant->reply_to_confirmed_at !== null) {
            return;
        }

        $tenant->update(['reply_to_confirmed_at' => now()]);

        Log::info('tenant.reply_to_confirmed', ['tenant_id' => $tenant->id]);
        $this->audit->handle('tenant.reply_to_confirmed', $tenant);
    }
}
