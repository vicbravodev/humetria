<?php

declare(strict_types=1);

namespace App\Modules\Assistant\Support\Readers;

use App\Modules\Assistant\Contracts\ComplianceReader;
use App\Modules\Assistant\Data\AssistantScope;
use App\Modules\Assistant\Data\ComplianceStatus;
use App\Modules\Assistant\Support\PanelLinks;
use App\Modules\Tenancy\Contracts\CompanyChannels;
use App\Modules\Tenancy\Contracts\CompanyNoticeTopics;
use App\Modules\Tenancy\Data\ChannelSetting;
use App\Modules\WorkerAccess\Contracts\NoticeMutes;
use Illuminate\Support\Arr;

/**
 * «WhatsApp», to the owner (who turns it on and accepts its words): on, off or paused until the new words are accepted; the
 * topics the company sends by mail only, and how many people muted each topic. States and counts, never who nor a number.
 */
final readonly class WhatsAppReader implements ComplianceReader
{
    public function __construct(
        private CompanyChannels $channels,
        private CompanyNoticeTopics $topics,
        private NoticeMutes $mutes,
        private PanelLinks $links,
    ) {}

    public function status(AssistantScope $scope): ComplianceStatus
    {
        $whatsApp = Arr::first($this->channels->settings($scope->tenantId), fn (ChannelSetting $setting): bool => $setting->channel === 'whatsapp');

        $summary = match (true) {
            // Off for the whole platform too: nothing goes by it, and Pendientes asks the owner for nothing meanwhile.
            ! config()->boolean('whatsapp.enabled') || $whatsApp?->enabled !== true => 'WhatsApp está apagado: las invitaciones y los avisos salen solo por correo.',
            $whatsApp->consentVersion !== config()->string('whatsapp.consent.version') => 'WhatsApp está en pausa: acepta el texto nuevo en Canales; mientras, todo sale por correo.',
            default => 'WhatsApp está encendido con el texto vigente. '.$this->topicsLine($scope->tenantId),
        };

        return new ComplianceStatus('whatsapp', 'WhatsApp', 'not_applicable', 'Informativo', $summary, $this->links->channels());
    }

    private function topicsLine(string $tenantId): string
    {
        $mailOnly = [];
        $muted = [];
        $counts = $this->mutes->counts();

        foreach ($this->topics->settings($tenantId) as $key => $setting) {
            if (! $setting->whatsAppEnabled) {
                $mailOnly[] = $setting->topic->label();
            }

            if (isset($counts[$key])) {
                $muted[] = $setting->topic->label().' '.$counts[$key];
            }
        }

        return ($mailOnly === [] ? 'Todos los temas de avisos van también por WhatsApp.' : 'Van solo por correo: '.Arr::join($mailOnly, ', ', ' y ').'.')
            .($muted === [] ? ' Nadie ha apagado un tema por WhatsApp.' : ' Personas que apagaron un tema por WhatsApp: '.implode(', ', $muted).'.');
    }
}
