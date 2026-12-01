<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Actions;

use App\Modules\Tenancy\Contracts\DemoCompanies;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\TenantChannel;
use App\Modules\Tenancy\Support\OwnerNotices;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Each morning, mails once the owner of every company whose WhatsApp is on with words of another version: it is paused
 * until they accept the current ones. Once per company and version, however many times it runs; never the demo, whose
 * session accepts the words again.
 */
final readonly class AskOwnersToReaccept
{
    public function __construct(private OwnerNotices $notices, private DemoCompanies $demos) {}

    /** @return int companies whose owner was asked */
    public function handle(): int
    {
        $version = config()->string('whatsapp.consent.version');
        $asked = 0;

        $tenants = Tenant::query()
            ->whereIn('id', TenantChannel::query()->withoutGlobalScope('tenant')->select('tenant_id')
                ->where('channel', 'whatsapp')->where('enabled', true)->where('consent_wording_version', '<>', $version)
                ->where(fn ($query) => $query->whereNull('consent_asked_version')->orWhere('consent_asked_version', '<>', $version)))
            ->when($this->demos->id(), fn ($query, string $demo) => $query->whereKeyNot($demo))
            ->orderBy('id')->get();

        // Told first, marked after: a mail that could not go out is asked again the next morning (the schedule runs it on one
        // server without overlapping, so no two runs tell the same company).
        foreach ($tenants as $tenant) {
            $this->notices->whatsAppConsentChanged($tenant);
            $this->mark($tenant, $version);
            Log::info('tenancy.whatsapp_consent_asked', ['tenant_id' => $tenant->id, 'version' => $version]);
            $asked++;
        }

        return $asked;
    }

    private function mark(Tenant $tenant, string $version): void
    {
        DB::table('tenant_channels')->where('tenant_id', $tenant->id)->where('channel', 'whatsapp')->update(['consent_asked_version' => $version]);
    }
}
