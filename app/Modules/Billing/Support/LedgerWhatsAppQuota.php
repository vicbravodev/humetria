<?php

declare(strict_types=1);

namespace App\Modules\Billing\Support;

use App\Modules\Billing\Contracts\UsageMeter;
use App\Modules\Billing\Contracts\WhatsAppQuota;
use App\Modules\Billing\Data\MessagePrice;
use App\Modules\Billing\Exceptions\WhatsAppQuotaExceeded;
use App\Modules\Tenancy\Contracts\CompanyChannels;
use App\Modules\Tenancy\Contracts\CurrentTenant;
use App\Modules\Tenancy\Contracts\DemoCompanies;
use App\Support\SupportContact;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Log;

final readonly class LedgerWhatsAppQuota implements WhatsAppQuota
{
    public function __construct(
        private CurrentTenant $tenant,
        private UsageQuota $quota,
        private CounterHold $hold,
        private CompanyChannels $channels,
        private MessagingCost $costs,
        private DemoCompanies $demos,
    ) {}

    public function price(string $category = 'UTILITY'): MessagePrice
    {
        $cost = $this->costs->at(CarbonImmutable::now(), $category);

        return new MessagePrice($cost->priceMicros, $cost->currency);
    }

    public function tryReserve(int $count, int $percent = 100): bool
    {
        try {
            $this->hold($count, $percent);

            return true;
        } catch (WhatsAppQuotaExceeded) {
            return false;
        }
    }

    public function reserve(int $count): void
    {
        $this->hold($count, 100);
    }

    private function hold(int $count, int $percent): void
    {
        if ($count < 1) {
            return;
        }

        $tenantId = $this->tenant->id();

        // The demo has no plan and is never billed (docs/operations/demo.md §5): its audience gets WhatsApp, held from nothing.
        if ($this->demos->isDemo($tenantId)) {
            return;
        }

        // Unlike mail, a company with no plan has no WhatsApp: its quota is zero. With a plan, every accepted message is
        // charged and the plan's quota is only a ceiling: the cap the owner chose replaces it, lower or higher.
        $planned = $this->quota->for($tenantId, UsageMeter::WHATSAPP, UsagePeriod::containing(CarbonImmutable::now()));
        $limit = $planned === 0 ? 0 : $this->channels->monthlyCap($tenantId, 'whatsapp') ?? $planned;
        $left = $this->hold->take($tenantId, UsageMeter::WHATSAPP, $count, $limit, intdiv($limit * $percent, 100));

        if ($left !== null) {
            Log::info('usage.whatsapp_refused', ['tenant_id' => $tenantId, 'count' => $count, 'quota' => $limit]);

            throw new WhatsAppQuotaExceeded('Tu cupo de WhatsApp del mes es de '.number_format($limit)." mensajes y te quedan {$left}; esto manda ".number_format($count).'. No se envió nada.'.SupportContact::sentence());
        }
    }
}
