<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Support;

use App\Modules\Notifications\Enums\AppPlatform;
use App\Modules\Notifications\Enums\PushKind;
use App\Modules\Notifications\Jobs\DeliverAppPush;
use App\Modules\Notifications\Jobs\DeliverPush;
use App\Modules\Notifications\Models\AppPushToken;
use App\Modules\Notifications\Models\PushSubscription;
use App\Modules\Tenancy\Contracts\CurrentTenant;
use App\Modules\Tenancy\Contracts\DemoCompanies;
use Illuminate\Support\Facades\Log;

/**
 * Sends a notice to each phone of a person of the current company: the web app's (Web Push) and the installed app's (APNs, FCM).
 * It takes the person and the kind of notice, a word from a closed list: what the phone shows for each kind is fixed, and there
 * is no way to pass anything else. A service that is not set up sends nothing. Nothing leaves the demo company.
 */
final readonly class PushNotifier
{
    public function __construct(private CurrentTenant $tenant, private DemoCompanies $demo) {}

    /** @throws \App\Modules\Tenancy\Exceptions\NoCurrentTenant outside a company */
    public function notify(string $employeeId, PushKind $kind): void
    {
        $this->notifyEach([$employeeId], $kind);
    }

    /**
     * The same notice to several people at once: their phones are read in one query per kind of app.
     *
     * @param  list<string>  $employeeIds
     *
     * @throws \App\Modules\Tenancy\Exceptions\NoCurrentTenant outside a company
     */
    public function notifyEach(array $employeeIds, PushKind $kind): void
    {
        $tenantId = $this->tenant->id();

        if ($this->demo->isDemo($tenantId)) {
            Log::debug('push.demo_blocked');

            return;
        }

        if (VapidConfig::fromConfig() !== null) {
            foreach (PushSubscription::query()->whereIn('employee_id', $employeeIds)->get() as $subscription) {
                dispatch(new DeliverPush($tenantId, $subscription->id, $kind));
            }
        }

        if (! ApnsConfig::present() && ! FcmConfig::present()) {
            return;
        }

        $tokens = AppPushToken::query()->whereIn('employee_id', $employeeIds)->get(['id', 'platform']);
        $ready = [
            AppPlatform::Ios->value => $tokens->contains('platform', AppPlatform::Ios) && ApnsConfig::fromConfig() !== null,
            AppPlatform::Android->value => $tokens->contains('platform', AppPlatform::Android) && FcmConfig::fromConfig() !== null,
        ];

        foreach ($tokens as $token) {
            if ($ready[$token->platform->value]) {
                dispatch(new DeliverAppPush($tenantId, $token->id, $kind));
            }
        }
    }
}
