<?php

declare(strict_types=1);

use App\Contracts\PendingWork;
use App\Data\PendingItem;
use App\Modules\Tenancy\Actions\AskOwnersToReaccept;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Notifications\WhatsAppConsentChanged;
use App\Modules\Tenancy\Support\PendingInbox;
use App\Modules\Tenancy\Support\WhatsAppConsentPending;
use Database\Factories\Tenancy\TenantChannelFactory;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;

mutates(WhatsAppConsentPending::class, AskOwnersToReaccept::class, WhatsAppConsentChanged::class);

beforeEach(function (): void {
    config(['whatsapp.enabled' => true]);
    [, $account] = paidCompany();
    $this->tenant = planFor($account, tenant: Tenant::factory()->create(['slug' => 'acme', 'trade_name' => 'Autopartes del Bajío']));
    $this->owner = memberOf($this->tenant, TenantRole::Owner);
    workIn($this->tenant);
});

/** WhatsApp on in `$tenant` with the words of `$version` accepted. */
function whatsAppAccepted(Tenant $tenant, string $version): void
{
    TenantChannelFactory::new()->for($tenant)->whatsAppEnabled()->create(['consent_wording_version' => $version]);
}

it('asks the owner in Pendientes to accept the new words when WhatsApp is paused by them', function (): void {
    whatsAppAccepted($this->tenant, '2026-11-18');
    $inbox = resolve(PendingInbox::class);

    expect(array_map(get_class(...), iterator_to_array(app()->tagged(PendingWork::TAG), false)))->toContain(WhatsAppConsentPending::class)
        ->and(resolve(WhatsAppConsentPending::class)->module())->toBe(PendingWork::COMPANY)
        ->and($inbox->counts($this->owner))->toMatchArray(['channels' => 1])
        ->and($inbox->page($this->owner, 'channels', 1)->items())->toEqual([new PendingItem(
            'channels',
            'Aceptar el texto nuevo de WhatsApp',
            null,
            null,
            '2026-12-01',
            null,
            '/admin/acme/channels',
            'Revisar',
        )]);
});

it('never asks HR, who may not accept the words', function (): void {
    whatsAppAccepted($this->tenant, '2026-11-18');

    expect(resolve(PendingInbox::class)->counts(memberOf($this->tenant, TenantRole::Hr)))->not->toHaveKey('channels');
});

it('waits for nothing when WhatsApp is off or its words are the current ones', function (): void {
    $source = resolve(WhatsAppConsentPending::class);

    expect($source->count($this->owner))->toBe(0);

    TenantChannelFactory::new()->for($this->tenant)->create(['channel' => 'whatsapp', 'enabled' => false, 'preference' => 2, 'consent_wording_version' => '2026-11-18']);

    expect($source->count($this->owner))->toBe(0)->and($source->items($this->owner, 10))->toBe([]);
});

it('leaves Pendientes once the owner accepts the new words', function (): void {
    whatsAppAccepted($this->tenant, '2026-11-18');

    $this->actingAs($this->owner)->put(route('tenant.channels.update', $this->tenant), ['mail_enabled' => true, 'whatsapp_enabled' => true, 'preferred' => 'mail', 'whatsapp_monthly_cap' => null, 'consent_accepted' => true])
        ->assertSessionHasNoErrors();

    expect(resolve(WhatsAppConsentPending::class)->count($this->owner))->toBe(0);
});

it('mails the owner of each paused company once per version, and again for a newer one', function (): void {
    Notification::fake();
    Log::spy();
    whatsAppAccepted($this->tenant, '2026-11-18');
    $current = Tenant::factory()->create();
    $currentOwner = memberOf($current, TenantRole::Owner);
    whatsAppAccepted($current, '2026-12-01');
    $off = Tenant::factory()->create();
    $offOwner = memberOf($off, TenantRole::Owner);
    TenantChannelFactory::new()->for($off)->create(['channel' => 'whatsapp', 'enabled' => false, 'preference' => 2, 'consent_wording_version' => '2026-11-18']);

    expect(resolve(AskOwnersToReaccept::class)->handle())->toBe(1)
        ->and(resolve(AskOwnersToReaccept::class)->handle())->toBe(0);

    Notification::assertSentToTimes($this->owner, WhatsAppConsentChanged::class, 1);
    Notification::assertNotSentTo([$currentOwner, $offOwner], WhatsAppConsentChanged::class);
    Log::shouldHaveReceived('info')->with('tenancy.whatsapp_consent_asked', ['tenant_id' => $this->tenant->id, 'version' => '2026-12-01'])->once();

    config(['whatsapp.consent.version' => '2027-03-01']);

    expect(resolve(AskOwnersToReaccept::class)->handle())->toBe(2);
    Notification::assertSentToTimes($this->owner, WhatsAppConsentChanged::class, 2);
    Notification::assertSentToTimes($currentOwner, WhatsAppConsentChanged::class, 1);
});

it('reports a mail that could not be sent, goes on with the other companies, and asks that one again the next morning', function (): void {
    whatsAppAccepted($this->tenant, '2026-11-18');
    $other = Tenant::factory()->create();
    memberOf($other, TenantRole::Owner);
    whatsAppAccepted($other, '2026-11-18');
    Illuminate\Support\Facades\Exceptions::fake();
    // The first mail cannot be queued; the second can.
    $mailer = new class implements Illuminate\Contracts\Notifications\Dispatcher
    {
        public int $calls = 0;

        public function send($notifiables, $notification): void
        {
            if ($this->calls++ === 0) {
                throw new RuntimeException('The queue is down.');
            }
        }

        public function sendNow($notifiables, $notification, ?array $channels = null): void
        {
            $this->send($notifiables, $notification);
        }
    };
    Notification::swap($mailer);

    expect(resolve(AskOwnersToReaccept::class)->handle())->toBe(1)
        ->and($mailer->calls)->toBe(2);
    Illuminate\Support\Facades\Exceptions::assertReported(fn (RuntimeException $failure): bool => $failure->getMessage() === 'The queue is down.');

    Notification::fake();

    expect(resolve(AskOwnersToReaccept::class)->handle())->toBe(1);
});

it('mails once when a run starts while another is still sending, as a manual run beside the scheduled one', function (): void {
    whatsAppAccepted($this->tenant, '2026-11-18');
    $sent = new ArrayObject;
    // The first run's send starts a second run before it returns: the second must find the company already asked.
    Notification::swap(new class($sent) implements Illuminate\Contracts\Notifications\Dispatcher
    {
        public function __construct(private ArrayObject $sent) {}

        public function send($notifiables, $notification): void
        {
            $this->sent->append($notification);

            if (count($this->sent) === 1) {
                expect(resolve(AskOwnersToReaccept::class)->handle())->toBe(0);
            }
        }

        public function sendNow($notifiables, $notification, ?array $channels = null): void
        {
            $this->send($notifiables, $notification);
        }
    });

    expect(resolve(AskOwnersToReaccept::class)->handle())->toBe(1)
        ->and($sent)->toHaveCount(1);
});

it('neither asks in Pendientes nor mails while WhatsApp is off for the whole platform', function (): void {
    Notification::fake();
    config(['whatsapp.enabled' => false]);
    whatsAppAccepted($this->tenant, '2026-11-18');

    expect(resolve(WhatsAppConsentPending::class)->count($this->owner))->toBe(0)
        ->and(resolve(WhatsAppConsentPending::class)->items($this->owner, 10))->toBe([])
        ->and(resolve(AskOwnersToReaccept::class)->handle())->toBe(0);

    Notification::assertNothingSent();
});

it('says in the mail that WhatsApp is paused and everything goes by mail until the owner accepts', function (): void {
    $mail = (new WhatsAppConsentChanged(App\Modules\Tenancy\Support\CompanyDirectory::summaryOf($this->tenant)))->toMail($this->owner);

    expect($mail->subject)->toBe('WhatsApp está en pausa en Autopartes del Bajío')
        ->and($mail->introLines)->toContain('Actualizamos el texto que aceptas para escribirle a tu gente por WhatsApp: ahora cubre también los avisos de sus trámites. Mientras no lo aceptes, todo sale por correo.')
        ->and($mail->actionText)->toBe('Revisar Canales')
        ->and($mail->actionUrl)->toBe(route('tenant.channels.edit', $this->tenant));
});

it('never mails the demo, whose session accepts the words again', function (): void {
    Notification::fake();
    $demo = Tenant::factory()->create(['is_demo' => true]);
    $demoOwner = memberOf($demo, TenantRole::Owner);
    whatsAppAccepted($demo, '2026-11-18');

    expect(resolve(AskOwnersToReaccept::class)->handle())->toBe(0);

    Notification::assertNotSentTo($demoOwner, WhatsAppConsentChanged::class);
});

it('runs every morning from the console', function (): void {
    Notification::fake();
    whatsAppAccepted($this->tenant, '2026-11-18');

    $this->artisan('tenancy:ask-whatsapp-consent')->expectsOutput('Avisos: 1')->assertSuccessful();

    Notification::assertSentToTimes($this->owner, WhatsAppConsentChanged::class, 1);
});
