<?php

declare(strict_types=1);

use App\Modules\Messaging\Contracts\WorkerInviteChannel;
use App\Modules\Messaging\Support\ChannelRules;
use App\Modules\Tenancy\Models\Tenant;
use Database\Factories\Tenancy\TenantChannelFactory;

mutates(ChannelRules::class);

beforeEach(function (): void {
    config(['whatsapp.enabled' => true, 'whatsapp.paused' => false, 'whatsapp.templates.worker_invite_v2' => true, 'messaging.recipient_keys' => [1 => base64_encode('a-key')]]);
    $this->tenant = Tenant::factory()->create();
});

it('invites people by WhatsApp when the company has it on, in any place of its order', function (int $preference): void {
    TenantChannelFactory::new()->for($this->tenant)->whatsAppEnabled()->create(['preference' => $preference]);

    expect(resolve(WorkerInviteChannel::class)->byWhatsApp($this->tenant->id))->toBeTrue();
})->with([1, 2]);

it('does not invite by WhatsApp when something is missing', function (Closure $setUp): void {
    $setUp->call($this);

    expect(resolve(WorkerInviteChannel::class)->byWhatsApp($this->tenant->id))->toBeFalse();
})->with([
    'the company has no WhatsApp' => [fn () => null],
    'the company turned it off' => [fn () => TenantChannelFactory::new()->for($this->tenant)->create(['channel' => 'whatsapp', 'enabled' => false])],
    'the owner accepted older words' => [fn () => TenantChannelFactory::new()->for($this->tenant)->whatsAppEnabled()->create(['consent_wording_version' => 'old'])],
    'the deployment has no WhatsApp' => [function (): void {
        TenantChannelFactory::new()->for($this->tenant)->whatsAppEnabled()->create();
        config(['whatsapp.enabled' => false]);
    }],
    'the invitation template is off' => [function (): void {
        TenantChannelFactory::new()->for($this->tenant)->whatsAppEnabled()->create();
        config(['whatsapp.templates.worker_invite_v2' => false]);
    }],
    'WhatsApp is paused' => [function (): void {
        TenantChannelFactory::new()->for($this->tenant)->whatsAppEnabled()->create();
        config(['whatsapp.paused' => true]);
    }],
]);

it('answers for the company asked, not the one being worked in', function (): void {
    TenantChannelFactory::new()->for($this->tenant)->whatsAppEnabled()->create();
    workIn(Tenant::factory()->create());

    expect(resolve(WorkerInviteChannel::class)->byWhatsApp($this->tenant->id))->toBeTrue();
});
