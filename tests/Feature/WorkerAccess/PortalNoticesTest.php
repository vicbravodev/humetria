<?php

declare(strict_types=1);

use App\Modules\Billing\Models\UsageCounter;
use App\Modules\Messaging\Contracts\InvitationLinks;
use App\Modules\Messaging\Contracts\WhatsAppGateway;
use App\Modules\Messaging\Data\FailureCause;
use App\Modules\Messaging\Data\InvitationReference;
use App\Modules\Messaging\Events\WhatsAppMessageFailed;
use App\Modules\Messaging\Jobs\SendWhatsAppMessage;
use App\Modules\Messaging\Models\Delivery;
use App\Modules\Messaging\Support\FakeWhatsAppGateway;
use App\Modules\Organization\Models\Employee;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\WorkerAccess\Contracts\PortalNotices;
use App\Modules\WorkerAccess\Data\PortalNotice;
use App\Modules\WorkerAccess\Events\PortalNoticeUndelivered;
use App\Modules\WorkerAccess\Listeners\AnnounceUndeliveredNotice;
use App\Modules\WorkerAccess\Models\PortalCode;
use App\Modules\WorkerAccess\Models\SentNotice;
use App\Modules\WorkerAccess\Support\PortalNoticeLinks;
use App\Modules\WorkerAccess\Support\PortalNoticeSender;
use Carbon\CarbonImmutable;
use Database\Factories\Tenancy\TenantChannelFactory;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;

mutates(PortalNoticeSender::class, PortalNoticeLinks::class, AnnounceUndeliveredNotice::class, SentNotice::class);

/*
 * A notice of the portal (an answer, a reminder) goes to the person through the channel the company put first for them: WhatsApp
 * with the short address of the page, or mail, which the module that sends it writes. Only ids and the template's words travel.
 */

beforeEach(function (): void {
    CarbonImmutable::setTestNow('2026-11-16 15:00:00');
    config(['whatsapp.enabled' => true, 'whatsapp.paused' => false, 'messaging.recipient_keys' => [1 => base64_encode('a-key')],
        'billing.versions.v2.plans.cumplimiento.quotas.whatsapp' => 100, 'whatsapp.templates.portal_notices' => true]);
    noticeCompany($this);
    Queue::fake();
});

/** A company that writes by WhatsApp first and mail second, and Ana, who has both. */
function noticeCompany(object $test, bool $demo = false): void
{
    [, $account] = paidCompany();
    $test->tenant = planFor($account, tenant: Tenant::factory()->create(['trade_name' => 'Acme', 'slug' => $demo ? 'demo' : 'acme', 'is_demo' => $demo]));
    TenantChannelFactory::new()->for($test->tenant)->whatsAppEnabled()->create(['preference' => 1]);
    TenantChannelFactory::new()->for($test->tenant)->create(['channel' => 'mail', 'preference' => 2]);
    workIn($test->tenant);
    app()->forgetScopedInstances();
    $test->ana = Employee::factory()->create(['tenant_id' => $test->tenant->id, 'email' => 'ana@acme.mx', 'mobile' => '+528186875767']);
}

function leaveNotice(string $employeeId, string $subjectId = 'the-request'): PortalNotice
{
    return new PortalNotice('leave_decision_v1', $employeeId, 'portal.vacations.show', ['Acme', 'lunes 16 de noviembre'], $subjectId);
}

it('sends the notice by WhatsApp when that is the person\'s channel, holds one message and leaves no mail to write', function (): void {
    Log::spy();

    $mail = resolve(PortalNotices::class)->send(leaveNotice($this->ana->id));

    $delivery = Delivery::query()->sole();
    $notice = SentNotice::query()->sole();
    expect($mail)->toBeNull()
        ->and($delivery->channel)->toBe('whatsapp')
        ->and($delivery->template)->toBe('leave_decision_v1')
        ->and($delivery->invitation_type)->toBe(InvitationReference::WORKER_PORTAL_NOTICE)
        ->and($delivery->invitation_id)->toBe($notice->id)
        ->and($notice->employee_id)->toBe($this->ana->id)
        ->and($notice->template)->toBe('leave_decision_v1')
        ->and($notice->route_name)->toBe('portal.vacations.show')
        ->and($notice->parameters)->toBe(['Acme', 'lunes 16 de noviembre'])
        ->and($notice->subject_id)->toBe('the-request')
        ->and(UsageCounter::query()->where('tenant_id', $this->tenant->id)->where('meter', 'whatsapp')->value('reserved'))->toBe(1);
    Queue::assertPushed(SendWhatsAppMessage::class, fn (SendWhatsAppMessage $job): bool => $job->deliveryId === $delivery->id);
    Log::shouldHaveReceived('info')->withArgs(fn (string $event, array $context = []): bool => $event === 'worker_access.notice_queued' && $context === ['notice_id' => $notice->id, 'template' => 'leave_decision_v1']);
});

it('leaves the mail to the module when mail is the person\'s channel', function (Closure $prepare): void {
    $prepare($this);

    expect(resolve(PortalNotices::class)->send(leaveNotice($this->ana->id)))->toBe('ana@acme.mx')
        ->and(Delivery::query()->count())->toBe(0)
        ->and(SentNotice::query()->count())->toBe(0);
})->with([
    'no mobile' => [fn ($test) => $test->ana->update(['mobile' => null])],
    'WhatsApp off in the company' => [fn ($test) => App\Modules\Tenancy\Models\TenantChannel::query()->withoutGlobalScopes()->where('tenant_id', $test->tenant->id)->where('channel', 'whatsapp')->update(['enabled' => false])],
    'WhatsApp off in the deployment' => [fn () => config(['whatsapp.enabled' => false])],
    'no WhatsApp left this month' => [fn () => config(['billing.versions.v2.plans.cumplimiento.quotas.whatsapp' => 0])],
]);

it('keeps every notice on mail until Victor turns them on: the owner\'s consent speaks only of survey invitations', function (): void {
    config(['whatsapp.templates.portal_notices' => false]);

    expect(resolve(PortalNotices::class)->send(leaveNotice($this->ana->id)))->toBe('ana@acme.mx')
        ->and(Delivery::query()->count())->toBe(0)
        ->and(SentNotice::query()->count())->toBe(0);
});

it('writes to nobody who left, was never there, or has no channel', function (Closure $prepare): void {
    $id = $prepare($this);

    expect(resolve(PortalNotices::class)->send(leaveNotice($id)))->toBeNull()
        ->and(Delivery::query()->count())->toBe(0);
})->with([
    'left' => [function ($test): string {
        $test->ana->update(['deactivated_at' => now()]);

        return $test->ana->id;
    }],
    'unknown' => [fn (): string => (string) Str::uuid()],
    'nothing to reach them' => [function ($test): string {
        $test->ana->update(['mobile' => null, 'email' => null]);

        return $test->ana->id;
    }],
]);

it('writes by both channels in the demo, as its invitations do', function (): void {
    noticeCompany($this, demo: true);

    expect(resolve(PortalNotices::class)->send(leaveNotice($this->ana->id)))->toBe('ana@acme.mx')
        ->and(Delivery::query()->count())->toBe(1);
});

it('tells Messaging, when it runs, the phone, the words and the code of the page, and nothing once the person cannot get it', function (): void {
    resolve(PortalNotices::class)->send(leaveNotice($this->ana->id));
    $notice = SentNotice::query()->sole();
    $links = collect(app()->tagged(InvitationLinks::TAG))->first(fn (InvitationLinks $links): bool => $links->type() === InvitationReference::WORKER_PORTAL_NOTICE);

    $message = $links?->whatsApp($notice->id);

    expect($message?->mobile)->toBe('+528186875767')
        ->and($message?->template)->toBe('leave_decision_v1')
        ->and($message?->bodyParameters)->toBe(['Acme', 'lunes 16 de noviembre'])
        ->and($message?->buttonSuffix)->toBe(PortalCode::for('portal.vacations.show'))
        ->and($links?->whatsApp((string) Str::uuid()))->toBeNull();

    $this->ana->update(['mobile' => null]);
    expect($links?->whatsApp($notice->id))->toBeNull();
    $this->ana->update(['mobile' => '+528186875767', 'deactivated_at' => now()]);
    expect($links?->whatsApp($notice->id))->toBeNull();
});

it('goes all the way to the gateway, and the button opens the page of the portal', function (): void {
    $gateway = new FakeWhatsAppGateway;
    app()->instance(WhatsAppGateway::class, $gateway);
    resolve(PortalNotices::class)->send(leaveNotice($this->ana->id));

    app()->call([new SendWhatsAppMessage(Delivery::query()->sole()->id), 'handle']);

    $sent = $gateway->sent()[0];
    expect($sent->template)->toBe('leave_decision_v1')
        ->and($sent->to)->toBe('+528186875767')
        ->and($sent->bodyParameters)->toBe(['Acme', 'lunes 16 de noviembre']);
    $this->get(route('worker.notice.short', $sent->buttonSuffix))->assertRedirect(route('portal.vacations.show', 'acme'));
});

it('announces a notice the WhatsApp could not deliver, so its module mails it', function (): void {
    Event::fake([PortalNoticeUndelivered::class]);
    Log::spy();
    resolve(PortalNotices::class)->send(leaveNotice($this->ana->id));
    $notice = SentNotice::query()->sole();
    workIn(Tenant::factory()->create());

    (new AnnounceUndeliveredNotice)->handle(failedNotice($notice, FailureCause::NoWhatsappAccount));

    Event::assertDispatched(PortalNoticeUndelivered::class, fn (PortalNoticeUndelivered $event): bool => $event->tenantId === $this->tenant->id
        && $event->template === 'leave_decision_v1' && $event->subjectId === 'the-request' && $event->employeeId === $this->ana->id);
    Log::shouldHaveReceived('info')->withArgs(fn (string $event, array $context = []): bool => $event === 'worker_access.notice_undelivered' && $context === ['notice_id' => $notice->id, 'cause' => 'no_whatsapp_account']);
});

it('announces nothing when the message is not a notice or the demo already mailed it', function (Closure $event): void {
    Event::fake([PortalNoticeUndelivered::class]);
    resolve(PortalNotices::class)->send(leaveNotice($this->ana->id));
    $notice = SentNotice::query()->sole();

    (new AnnounceUndeliveredNotice)->handle($event($this, $notice));

    Event::assertNotDispatched(PortalNoticeUndelivered::class);
})->with([
    'an invitation' => [fn ($test, SentNotice $notice): WhatsAppMessageFailed => new WhatsAppMessageFailed((string) Str::uuid(), $test->tenant->id, CarbonImmutable::now(), new InvitationReference(InvitationReference::CAMPAIGN_PARTICIPANT, $notice->id, InvitationReference::CAMPAIGN, $notice->id), FailureCause::NoWhatsappAccount)],
    'a notice that is gone' => [fn ($test, SentNotice $notice): WhatsAppMessageFailed => failedNotice(tap($notice->replicate(), fn (SentNotice $gone) => $gone->id = (string) Str::uuid()), FailureCause::NoWhatsappAccount)],
    'the demo' => [function ($test): WhatsAppMessageFailed {
        noticeCompany($test, demo: true);
        resolve(PortalNotices::class)->send(leaveNotice($test->ana->id));

        return failedNotice(SentNotice::query()->sole(), FailureCause::NoWhatsappAccount);
    }],
]);

it('announces it whatever the cause: nobody sends a notice again, and a paused message never goes later', function (FailureCause $cause): void {
    Event::fake([PortalNoticeUndelivered::class]);
    resolve(PortalNotices::class)->send(leaveNotice($this->ana->id));

    (new AnnounceUndeliveredNotice)->handle(failedNotice(SentNotice::query()->sole(), $cause));

    Event::assertDispatchedTimes(PortalNoticeUndelivered::class, 1);
})->with([FailureCause::Paused, FailureCause::SpamLimited, FailureCause::EcosystemBlocked, FailureCause::UnknownError, FailureCause::OptedOut, FailureCause::InvitationClosed]);

it('mails a person without a mobile even when the company switched mail off for its invitations', function (): void {
    App\Modules\Tenancy\Models\TenantChannel::query()->withoutGlobalScopes()->where('tenant_id', $this->tenant->id)->where('channel', 'mail')->update(['enabled' => false]);
    app()->forgetScopedInstances();
    $this->ana->update(['mobile' => null]);

    expect(resolve(PortalNotices::class)->send(leaveNotice($this->ana->id)))->toBe('ana@acme.mx');
});

it('keeps each company\'s notices apart', function (): void {
    resolve(PortalNotices::class)->send(leaveNotice($this->ana->id));
    workIn(Tenant::factory()->create());

    expect(SentNotice::query()->count())->toBe(0);
});

it('forgets a notice a month after it was sent: by then its message ended long ago', function (): void {
    resolve(PortalNotices::class)->send(leaveNotice($this->ana->id));
    $this->travel(31)->days();
    resolve(PortalNotices::class)->send(leaveNotice($this->ana->id, 'another'));

    $this->artisan('model:prune', ['--model' => [SentNotice::class]])->assertSuccessful();

    expect(SentNotice::query()->pluck('subject_id')->all())->toBe(['another']);
});

function failedNotice(SentNotice $notice, FailureCause $cause): WhatsAppMessageFailed
{
    return new WhatsAppMessageFailed((string) Str::uuid(), $notice->tenant_id, CarbonImmutable::now(), new InvitationReference(InvitationReference::WORKER_PORTAL_NOTICE, $notice->id, InvitationReference::WORKER_PORTAL_NOTICE, $notice->id, $notice->template), $cause);
}
