<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Support;

use App\Contracts\PendingWork;
use App\Data\PendingItem;
use App\Models\User;
use App\Modules\Tenancy\Contracts\Companies;
use App\Modules\Tenancy\Models\TenantChannel;

/**
 * WhatsApp on with words of another version than the current one: it is paused until the owner accepts the new ones, and
 * Pendientes asks for it (not while WhatsApp is off for the whole platform). Of the company, not of a module; only for whoever may accept them (the owner).
 */
final readonly class WhatsAppConsentPending implements PendingWork
{
    public function __construct(private Companies $companies) {}

    public function module(): string
    {
        return PendingWork::COMPANY;
    }

    public function appliesTo(User $user): bool
    {
        return $user->can('manage-members');
    }

    public function count(User $user): int
    {
        return $this->paused() ? 1 : 0;
    }

    public function items(User $user, int $limit): array
    {
        if (! $this->paused()) {
            return [];
        }

        return [new PendingItem(
            'channels',
            'Aceptar el texto nuevo de WhatsApp',
            null,
            null,
            // The current version is the day its words took effect: since then the company waits (Pendientes reads a day
            // still ahead as today).
            config()->string('whatsapp.consent.version'),
            null,
            route('tenant.channels.edit', ['tenant' => $this->companies->current()->slug], false),
            'Revisar',
        )];
    }

    private function paused(): bool
    {
        return config()->boolean('whatsapp.enabled') && TenantChannel::query()->where('channel', 'whatsapp')->where('enabled', true)
            ->where('consent_wording_version', '<>', config()->string('whatsapp.consent.version'))->exists();
    }
}
