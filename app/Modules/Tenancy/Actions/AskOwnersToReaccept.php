<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Actions;

use App\Modules\Tenancy\Contracts\DemoCompanies;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\TenantChannel;
use App\Modules\Tenancy\Support\OwnerNotices;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Each morning, mails once the owner of every company whose WhatsApp is on with words of another version: it is paused
 * until they accept the current ones. Once per company and version, however many runs (the scheduled one and a manual one)
 * meet: each company is claimed in one statement before its mail; a mail that cannot be queued is reported and gives the claim
 * back, so the next morning asks again, and the other companies are asked anyway. Never the demo, whose session accepts the words again, nor while WhatsApp is off for the platform.
 */
final readonly class AskOwnersToReaccept
{
    public function __construct(private OwnerNotices $notices, private DemoCompanies $demos) {}

    /** @return int companies whose owner was asked */
    public function handle(): int
    {
        if (! config()->boolean('whatsapp.enabled')) {
            return 0;
        }

        $version = config()->string('whatsapp.consent.version');
        $asked = 0;

        $tenants = Tenant::query()
            ->whereIn('id', TenantChannel::query()->withoutGlobalScope('tenant')->select('tenant_id')
                ->where('channel', 'whatsapp')->where('enabled', true)->where('consent_wording_version', '<>', $version)
                ->whereRaw('consent_asked_version IS DISTINCT FROM ?', [$version]))
            ->when($this->demos->id(), fn ($query, string $demo) => $query->whereKeyNot($demo))
            ->orderBy('id')->get();

        foreach ($tenants as $tenant) {
            $before = $this->claim($tenant, $version);

            if ($before === false) {
                continue; // another run, manual or scheduled, asked it first
            }

            try {
                $this->notices->whatsAppConsentChanged($tenant);
            } catch (Throwable $failure) {
                // Not queued: give the mark back, so the next morning asks again; one company's failure never keeps the others from being asked.
                DB::table('tenant_channels')->where('tenant_id', $tenant->id)->where('channel', 'whatsapp')->update(['consent_asked_version' => $before]);
                report($failure);

                continue;
            }

            Log::info('tenancy.whatsapp_consent_asked', ['tenant_id' => $tenant->id, 'version' => $version]);
            $asked++;
        }

        return $asked;
    }

    /**
     * Takes the right to ask this company for this version, in one statement, before the mail: only one run, manual or
     * scheduled, gets it. Returns the version asked before (null if none), or false when another run took it.
     */
    private function claim(Tenant $tenant, string $version): string|false|null
    {
        $rows = DB::select(
            'UPDATE tenant_channels AS taken SET consent_asked_version = ? FROM tenant_channels AS was
             WHERE taken.id = was.id AND taken.tenant_id = ? AND taken.channel = ? AND taken.consent_asked_version IS DISTINCT FROM ?
             RETURNING was.consent_asked_version AS before',
            [$version, $tenant->id, 'whatsapp', $version],
        );

        if ($rows === []) {
            return false;
        }

        $before = data_get($rows, '0.before');

        return is_string($before) ? $before : null;
    }
}
