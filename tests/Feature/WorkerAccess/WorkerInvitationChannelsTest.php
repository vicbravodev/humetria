<?php

declare(strict_types=1);

use App\Modules\Billing\Models\UsageCounter;
use App\Modules\Messaging\Contracts\WhatsAppGateway;
use App\Modules\Messaging\Data\FailureCause;
use App\Modules\Messaging\Data\InvitationReference;
use App\Modules\Messaging\Events\WhatsAppMessageFailed;
use App\Modules\Messaging\Models\Delivery;
use App\Modules\Messaging\Support\FakeWhatsAppGateway;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\WorkerAccess\Contracts\WorkerInvitations;
use App\Modules\WorkerAccess\Data\InvitationOutcome;
use App\Modules\WorkerAccess\Listeners\FallBackToMail;
use App\Modules\WorkerAccess\Models\WorkerAccessLink;
use App\Modules\WorkerAccess\Notifications\WorkerInvitation;
use App\Modules\WorkerAccess\Support\WorkerInvitationLinks;
use Carbon\CarbonImmutable;
use Database\Factories\Organization\EmployeeFactory;
use Database\Factories\Tenancy\TenantChannelFactory;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

mutates(FallBackToMail::class, WorkerInvitationLinks::class);

/*
 * The invitation to the portal goes by mail and by WhatsApp at once, each complete and on its own (Victor, 2026-12-11: two
 * channels, so if one fails or goes unseen the other is there; neither stands in for the other). The mail whenever the person has
 * an address; the WhatsApp (`worker_invite_v2`, behind the switch Victor turns on once Meta approves the template) whenever the
 * company's channel reaches their mobile and the quota has a message. A WhatsApp that fails sends no second mail: it already went.
 */

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-11-16 15:00:00', 'UTC'));
    Http::preventStrayRequests();
    config(['whatsapp.enabled' => true, 'whatsapp.paused' => false, 'whatsapp.templates.worker_invite_v2' => true,
        'messaging.recipient_keys' => [1 => base64_encode('a-key')], 'billing.versions.v2.plans.cumplimiento.quotas.whatsapp' => 100]);
    [, $account] = paidCompany();
    $this->tenant = planFor($account, tenant: Tenant::factory()->create(['trade_name' => 'Acme', 'slug' => 'acme']));
    $this->rh = ownerOf($this->tenant);
    workIn($this->tenant);
    TenantChannelFactory::new()->for($this->tenant)->whatsAppEnabled()->create(['preference' => 1]);
    TenantChannelFactory::new()->for($this->tenant)->create(['channel' => 'mail', 'preference' => 2]);
    $this->ana = EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id, 'name' => 'Ana López', 'email' => 'ana@acme.mx', 'mobile' => '+528186875700']);
    $this->gateway = new FakeWhatsAppGateway;
    app()->instance(WhatsAppGateway::class, $this->gateway);
});

/** The WhatsApp messages the company holds or used this month. */
function portalWhatsAppUse(Tenant $tenant): array
{
    $counter = UsageCounter::query()->where('tenant_id', $tenant->id)->where('meter', 'whatsapp')->first();

    return ['used' => (int) ($counter->used ?? 0), 'reserved' => (int) ($counter->reserved ?? 0)];
}

function portalFailure(WorkerAccessLink $link, FailureCause $cause = FailureCause::NoWhatsappAccount, string $type = 'worker_access_link'): WhatsAppMessageFailed
{
    return new WhatsAppMessageFailed((string) Str::uuid(), $link->tenant_id, CarbonImmutable::now(), new InvitationReference($type, $link->id, 'worker_access', $link->id), $cause);
}

it('sends the portal invitation by mail and by WhatsApp at once when the company can', function (): void {
    $outcome = resolve(WorkerInvitations::class)->send($this->ana->id, $this->rh->id);

    $link = WorkerAccessLink::query()->sole();
    expect($outcome)->toEqual(new InvitationOutcome(InvitationOutcome::SENT))
        ->and($this->gateway->sent())->toHaveCount(1);
    $message = $this->gateway->sent()[0];
    expect($message->to)->toBe('+528186875700')
        ->and($message->template)->toBe('worker_invite_v2')
        ->and($message->bodyParameters)->toBe(['Acme'])
        ->and(WorkerAccessLink::findPending($message->buttonSuffix)?->id)->toBe($link->id)
        // Both channels, each on its own; the WhatsApp took its place from a hold of the company's quota.
        ->and(Delivery::query()->where('invitation_id', $link->id)->pluck('channel')->sort()->values()->all())->toBe(['mail', 'whatsapp'])
        ->and(portalWhatsAppUse($this->tenant))->toBe(['used' => 1, 'reserved' => 0]);
});

it('mails first and then holds the WhatsApp from the quota, whichever channel the company puts first (here the mail)', function (): void {
    App\Modules\Tenancy\Models\TenantChannel::query()->withoutGlobalScopes()->where('tenant_id', $this->tenant->id)->where('channel', 'whatsapp')->update(['preference' => 2]);
    App\Modules\Tenancy\Models\TenantChannel::query()->withoutGlobalScopes()->where('tenant_id', $this->tenant->id)->where('channel', 'mail')->update(['preference' => 1]);
    Notification::fake();

    resolve(WorkerInvitations::class)->send($this->ana->id, $this->rh->id);

    // The mail goes now, before anything is queued: if it fails, the link is revoked with no WhatsApp on its way.
    Notification::assertSentOnDemand(WorkerInvitation::class, fn (WorkerInvitation $notice, array $channels, AnonymousNotifiable $notifiable): bool => $channels === ['mail', 'whatsapp']
        && $notifiable->routes === ['mail' => 'ana@acme.mx', 'whatsapp' => '+528186875700']);
    expect(portalWhatsAppUse($this->tenant))->toBe(['used' => 0, 'reserved' => 1]);
});

it('holds the message from the quota, and sends by mail only when the quota is used up', function (): void {
    config(['billing.versions.v2.plans.cumplimiento.quotas.whatsapp' => 0]);
    Notification::fake();

    resolve(WorkerInvitations::class)->send($this->ana->id, $this->rh->id);

    Notification::assertSentOnDemand(WorkerInvitation::class, fn (WorkerInvitation $notice, array $channels, AnonymousNotifiable $notifiable): bool => $channels === ['mail'] && $notifiable->routes === ['mail' => 'ana@acme.mx']);
});

it('sends the portal invitation by mail while the template is off, even when WhatsApp comes first', function (): void {
    config(['whatsapp.templates.worker_invite_v2' => false]);
    Notification::fake();

    resolve(WorkerInvitations::class)->send($this->ana->id, $this->rh->id);

    Notification::assertSentOnDemand(WorkerInvitation::class, fn (WorkerInvitation $notice, array $channels, AnonymousNotifiable $notifiable): bool => $channels === ['mail'] && $notifiable->routes === ['mail' => 'ana@acme.mx']);
    expect($this->gateway->sent())->toBe([])->and(portalWhatsAppUse($this->tenant))->toBe(['used' => 0, 'reserved' => 0]);
});

it('still mails the invitation when the company has no channel that reaches the person', function (): void {
    App\Modules\Tenancy\Models\TenantChannel::query()->withoutGlobalScopes()->where('tenant_id', $this->tenant->id)->update(['enabled' => false]);
    Notification::fake();

    resolve(WorkerInvitations::class)->send($this->ana->id, $this->rh->id);

    Notification::assertSentOnDemand(WorkerInvitation::class, fn (WorkerInvitation $notice, array $channels, AnonymousNotifiable $notifiable): bool => $channels === ['mail'] && $notifiable->routes === ['mail' => 'ana@acme.mx']);
});

it('mails nothing more when the WhatsApp fails: the mail went with it, and the link still opens', function (): void {
    Log::spy();
    Notification::fake();

    resolve(WorkerInvitations::class)->send($this->ana->id, $this->rh->id);
    $link = WorkerAccessLink::query()->sole();
    Notification::fake();
    event(portalFailure($link));

    Notification::assertNothingSent();
    expect(WorkerAccessLink::query()->count())->toBe(1)
        ->and($link->fresh()?->revoked_at)->toBeNull();
    Log::shouldHaveReceived('info')->withArgs(fn (string $event, array $context = []): bool => $event === 'worker_access.fallback_unneeded' && $context === ['link_id' => $link->id, 'cause' => 'no_whatsapp_account'])->once();
});

it('sends nothing for a link that no longer opens, and stops one that only the failed WhatsApp carried', function (Closure $prepare, bool $revoked): void {
    Notification::fake();
    resolve(WorkerInvitations::class)->send($this->ana->id, $this->rh->id);
    $link = WorkerAccessLink::query()->sole();
    $prepare($this, $link);
    Notification::fake();

    event(portalFailure($link));

    Notification::assertNothingSent();
    expect($link->fresh()?->revoked_at !== null)->toBe($revoked);
})->with([
    'used' => [fn ($test, WorkerAccessLink $link) => $link->update(['used_at' => now()]), false],
    'expired' => [fn ($test) => $test->travel(49)->hours(), false],
    'the person left' => [fn ($test) => $test->ana->update(['deactivated_at' => now()]), true],
    'without email' => [fn ($test) => $test->ana->update(['email' => null]), true],
]);

it('does not mail again in the demo, which sent the link by mail and WhatsApp at once', function (): void {
    $demo = Tenant::factory()->demo()->create(['trade_name' => 'Demo']);
    workIn($demo);
    TenantChannelFactory::new()->for($demo)->create(['channel' => 'mail', 'preference' => 1]);
    TenantChannelFactory::new()->for($demo)->whatsAppEnabled()->create(['preference' => 2]);
    $guest = EmployeeFactory::new()->create(['tenant_id' => $demo->id, 'email' => 'publico@example.test', 'mobile' => '+528186875701']);
    Notification::fake();

    resolve(WorkerInvitations::class)->send($guest->id, ownerOf($demo)->id);
    Notification::assertSentOnDemand(WorkerInvitation::class, fn (WorkerInvitation $notice, array $channels): bool => $channels === ['mail', 'whatsapp']);
    $link = WorkerAccessLink::query()->sole();
    Notification::fake();

    event(portalFailure($link));

    Notification::assertNothingSent();
});

it('does nothing for a cause the mail does not take over from, or an invitation of another module', function (FailureCause $cause, string $type): void {
    Notification::fake();
    resolve(WorkerInvitations::class)->send($this->ana->id, $this->rh->id);
    $link = WorkerAccessLink::query()->sole();
    Notification::fake();

    event(portalFailure($link, $cause, $type));

    Notification::assertNothingSent();
})->with([
    'paused' => [FailureCause::Paused, 'worker_access_link'],
    'another module' => [FailureCause::NoWhatsappAccount, InvitationReference::CAMPAIGN_PARTICIPANT],
]);

it('gives the WhatsApp job nothing to send once the link no longer opens, the person left or has no mobile', function (): void {
    $links = resolve(WorkerInvitationLinks::class);
    resolve(WorkerInvitations::class)->send($this->ana->id, $this->rh->id);
    $link = WorkerAccessLink::query()->sole();

    expect($links->whatsApp($link->id)?->mobile)->toBe('+528186875700')
        ->and($links->whatsApp((string) Str::uuid()))->toBeNull();

    App\Modules\Organization\Models\Employee::query()->whereKey($this->ana->id)->update(['mobile' => null]);
    expect($links->whatsApp($link->id))->toBeNull();

    App\Modules\Organization\Models\Employee::query()->whereKey($this->ana->id)->update(['mobile' => '+528186875700', 'deactivated_at' => now()]);
    expect($links->whatsApp($link->id))->toBeNull();

    App\Modules\Organization\Models\Employee::query()->whereKey($this->ana->id)->update(['deactivated_at' => null]);
    $link->forceFill(['used_at' => now()])->save();
    expect($links->whatsApp($link->id))->toBeNull();
});

describe('a person without email but with a mobile', function (): void {
    beforeEach(function (): void {
        $this->ana->update(['email' => null]);
    });

    it('gets the invitation by WhatsApp: RH never sees the link, and the audit trail says RH did not deliver it', function (): void {
        $outcome = resolve(WorkerInvitations::class)->send($this->ana->id, $this->rh->id);

        expect($outcome)->toEqual(new InvitationOutcome(InvitationOutcome::SENT))
            ->and($this->gateway->sent())->toHaveCount(1)
            ->and($this->gateway->sent()[0]->to)->toBe('+528186875700')
            ->and(App\Models\AuditEntry::query()->where('event', 'worker_access.link_issued')->sole()->metadata)->toMatchArray(['delivered_by_rh' => false]);
    });

    it('is handed the link by RH, as before, when the template is off or the quota is used up', function (array $config): void {
        config($config);

        $outcome = resolve(WorkerInvitations::class)->send($this->ana->id, $this->rh->id);

        expect($outcome->status)->toBe(InvitationOutcome::WITHOUT_EMAIL)
            ->and($outcome->url)->toBeString()
            ->and($this->gateway->sent())->toBe([])
            ->and(App\Models\AuditEntry::query()->where('event', 'worker_access.link_issued')->sole()->metadata)->toMatchArray(['delivered_by_rh' => true]);
    })->with([
        'template off' => [['whatsapp.templates.worker_invite_v2' => false]],
        'quota used up' => [['billing.versions.v2.plans.cumplimiento.quotas.whatsapp' => 0]],
    ]);

    it('is invited by the center batch, and the worker sends the WhatsApp', function (): void {
        $center = App\Modules\Tenancy\Models\WorkCenter::query()->findOrFail($this->ana->work_center_id);
        EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $center->id, 'email' => null, 'mobile' => null]);
        // Only the batch's jobs are held: the WhatsApp the worker sends goes through.
        Illuminate\Support\Facades\Queue::fake([App\Modules\WorkerAccess\Jobs\SendWorkerInvitation::class]);

        expect(resolve(App\Modules\WorkerAccess\Actions\InviteCenter::class)->handle($center->id, $this->rh->id))->toMatchArray(['sent' => 1, 'without_email' => 1]);
        Illuminate\Support\Facades\Queue::assertPushed(App\Modules\WorkerAccess\Jobs\SendWorkerInvitation::class, fn ($job): bool => $job->employeeId === $this->ana->id);

        app()->call((new App\Modules\WorkerAccess\Jobs\SendWorkerInvitation($this->tenant->id, $this->ana->id, $this->rh->id))->handle(...));

        expect($this->gateway->sent())->toHaveCount(1);
    });

    it('leaves no link behind when the worker can no longer reach them: nobody would hand it over', function (): void {
        config(['billing.versions.v2.plans.cumplimiento.quotas.whatsapp' => 0]);
        Log::spy();

        app()->call((new App\Modules\WorkerAccess\Jobs\SendWorkerInvitation($this->tenant->id, $this->ana->id, $this->rh->id))->handle(...));

        expect(WorkerAccessLink::query()->count())->toBe(0)
            ->and($this->gateway->sent())->toBe([]);
        Log::shouldHaveReceived('info')->withArgs(fn (string $event, array $context = []): bool => $event === 'worker_access.invitation_skipped'
            && $context === ['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'reason' => 'unreachable'])->once();
    });

    it('loses the link when the WhatsApp fails for good, so the person shows as not invited', function (): void {
        resolve(WorkerInvitations::class)->send($this->ana->id, $this->rh->id);
        $link = WorkerAccessLink::query()->sole();
        Notification::fake();

        event(portalFailure($link));

        Notification::assertNothingSent();
        expect($link->fresh()?->revoked_at)->not->toBeNull();
    });

    it('is shown to RH as reached by WhatsApp, and RH is told the invitation went without seeing the link', function (): void {
        $this->actingAs($this->rh)
            ->get(route('tenant.worker-access.index', 'acme'))
            ->assertInertia(fn (Inertia\Testing\AssertableInertia $page) => $page->where('people.data.0.hasEmail', false)->where('people.data.0.reachableByWhatsApp', true));

        $this->actingAs($this->rh)
            ->post(route('tenant.worker-access.invite', 'acme'), ['employee_id' => $this->ana->id])
            ->assertSessionHas('inertia.flash_data.toast', ['type' => 'success', 'message' => 'Enviamos la invitación a Ana López.'])
            ->assertSessionMissing('inertia.flash_data.accessLink');
    });

    it('is not shown as reached by WhatsApp while the template is off', function (): void {
        config(['whatsapp.templates.worker_invite_v2' => false]);

        $this->actingAs($this->rh)
            ->get(route('tenant.worker-access.index', 'acme'))
            ->assertInertia(fn (Inertia\Testing\AssertableInertia $page) => $page->where('people.data.0.reachableByWhatsApp', false));
    });
});

it('leaves for RH, in the center batch, who has no email while the template is off, though they have a mobile', function (): void {
    config(['whatsapp.templates.worker_invite_v2' => false]);
    $this->ana->update(['email' => null]);
    Illuminate\Support\Facades\Queue::fake([App\Modules\WorkerAccess\Jobs\SendWorkerInvitation::class]);

    expect(resolve(App\Modules\WorkerAccess\Actions\InviteCenter::class)->handle($this->ana->work_center_id, $this->rh->id))->toMatchArray(['sent' => 0, 'without_email' => 1]);
    Illuminate\Support\Facades\Queue::assertNothingPushed();
});

it('skips and logs a link whose token no longer derives after APP_KEY rotates, by WhatsApp', function (): void {
    Notification::fake();
    resolve(WorkerInvitations::class)->send($this->ana->id, $this->rh->id);
    $link = WorkerAccessLink::query()->sole();
    config(['app.key' => 'base64:'.base64_encode(str_repeat('k', 32))]);
    Log::spy();
    Notification::fake();

    // The token rebuilt with the new key would not open the link: nothing goes out with a dead button or address.
    expect(resolve(WorkerInvitationLinks::class)->whatsApp($link->id))->toBeNull();
    event(portalFailure($link));

    Notification::assertNothingSent();
    Log::shouldHaveReceived('warning')->withArgs(fn (string $event, array $context = []): bool => $event === 'worker_access.link_token_unrecoverable' && $context === ['link_id' => $link->id])->once();
});

it('tries the listener of a failed WhatsApp three times, a minute and five minutes apart', function (): void {
    $listener = new FallBackToMail;

    expect($listener->tries)->toBe(3)->and($listener->backoff)->toBe([60, 300]);
});
