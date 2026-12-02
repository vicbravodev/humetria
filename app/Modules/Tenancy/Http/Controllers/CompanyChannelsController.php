<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Billing\Contracts\CompanyPlans;
use App\Modules\Billing\Contracts\UsageMeter;
use App\Modules\Billing\Contracts\WhatsAppQuota;
use App\Modules\Messaging\Contracts\DeliverySummary;
use App\Modules\Tenancy\Actions\SaveNoticeTopics;
use App\Modules\Tenancy\Actions\UpdateCompanyChannels;
use App\Modules\Tenancy\Contracts\CompanyChannels;
use App\Modules\Tenancy\Contracts\CompanyNoticeTopics;
use App\Modules\Tenancy\Contracts\DemoCompanies;
use App\Modules\Tenancy\Data\ChannelSetting;
use App\Modules\Tenancy\Data\NoticeTopicSetting;
use App\Modules\Tenancy\Http\Requests\UpdateCompanyChannelsRequest;
use App\Modules\Tenancy\Http\Requests\UpdateNoticeTopicsRequest;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\WorkerAccess\Contracts\NoticeMutes;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/** «Canales de comunicación»: through which channels the company's people are written to. The owner's. */
final class CompanyChannelsController extends Controller
{
    public function __construct(private readonly CompanyNoticeTopics $topics, private readonly DeliverySummary $deliveries, private readonly NoticeMutes $mutes) {}

    public function edit(Tenant $tenant, CompanyChannels $channels, CompanyPlans $plans, WhatsAppQuota $quota, UsageMeter $usage, DemoCompanies $demo): Response
    {
        Gate::authorize('manage-members');

        $snapshot = $usage->snapshot($tenant->id, UsageMeter::WHATSAPP);
        $price = $quota->price();
        $marketing = $quota->price('MARKETING');

        return Inertia::render('tenancy/channels', [
            'channels' => array_map(fn (ChannelSetting $setting): array => [
                'channel' => $setting->channel,
                'enabled' => $setting->enabled,
                'preference' => $setting->preference,
                'monthlyCap' => $setting->monthlyCap,
                'consentVersion' => $setting->consentVersion,
            ], $channels->settings($tenant->id)),
            'whatsAppAvailable' => config()->boolean('whatsapp.enabled'),
            'hasPlan' => $plans->current($tenant->id) !== null,
            'consent' => [
                'version' => config()->string('whatsapp.consent.version'),
                'text' => str_replace('{empresa}', $tenant->trade_name, config()->string('whatsapp.consent.text')),
            ],
            'costNotice' => str_replace(['{precio}', '{precio_marketing}'], [$price->label(), $marketing->label()], config()->string('whatsapp.cost_notice')),
            'whatsAppPrice' => ['micros' => $price->micros, 'currency' => $price->currency],
            'marketingPrice' => ['micros' => $marketing->micros, 'currency' => $marketing->currency],
            'noticeTopics' => $this->noticeTopics($tenant->id, $quota),
            'consentPaused' => $channels->whatsAppAwaitingConsent($tenant->id),
            'whatsAppQuota' => ['used' => $snapshot->used, 'quota' => $snapshot->quota],
            // The demo writes by every channel (ChannelRules): in a guided session its WhatsApp goes for real, and the page says so.
            'isDemo' => $demo->isDemo($tenant->id),
        ]);
    }

    public function update(UpdateCompanyChannelsRequest $request, Tenant $tenant, UpdateCompanyChannels $update): RedirectResponse
    {
        $update->handle($tenant->id, $request->toData(), $request->user()?->id);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Guardamos los canales de comunicación.']);

        return back();
    }

    public function updateNotices(UpdateNoticeTopicsRequest $request, Tenant $tenant, SaveNoticeTopics $save): RedirectResponse
    {
        $save->handle($tenant->id, $request->toData(), $request->user()?->id);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Guardamos los avisos.']);

        return back();
    }

    /**
     * Each topic as the owner decided it, what it cost by WhatsApp in the last 30 days (null without a message) and how many
     * people muted it: counts only, never who.
     *
     * @return list<array{topic: string, label: string, whatsAppEnabled: bool, personCanMute: bool, personMayMute: bool, monthlyCostMicros: int|null, mutedCount: int}>
     */
    private function noticeTopics(string $tenantId, WhatsAppQuota $quota): array
    {
        $accepted = $this->deliveries->acceptedByTopicSince(CarbonImmutable::now()->subDays(30));
        $muted = $this->mutes->counts();
        $prices = [];

        return array_values(array_map(function (NoticeTopicSetting $setting) use ($accepted, $muted, $quota, &$prices): array {
            $cost = null;

            foreach ($accepted[$setting->topic->value] ?? [] as $category => $count) {
                $cost = ($cost ?? 0) + $count * ($prices[$category] ??= $quota->price($category)->micros);
            }

            return [
                'topic' => $setting->topic->value,
                'label' => $setting->topic->label(),
                'whatsAppEnabled' => $setting->whatsAppEnabled,
                'personCanMute' => $setting->personCanMute,
                'personMayMute' => $setting->topic->personMayMute(),
                'monthlyCostMicros' => $cost,
                'mutedCount' => $muted[$setting->topic->value] ?? 0,
            ];
        }, $this->topics->settings($tenantId)));
    }
}
