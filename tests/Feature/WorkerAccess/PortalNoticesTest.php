<?php

declare(strict_types=1);

use App\Modules\Billing\Contracts\WhatsAppQuota;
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
use App\Modules\Tenancy\Data\NoticeTopic;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\TenantChannel;
use App\Modules\WorkerAccess\Contracts\PortalNotices;
use App\Modules\WorkerAccess\Data\PortalNotice;
use App\Modules\WorkerAccess\Listeners\AnnounceUndeliveredNotice;
use App\Modules\WorkerAccess\Models\PortalCode;
use App\Modules\WorkerAccess\Models\SentNotice;
use App\Modules\WorkerAccess\Support\PortalNoticeLinks;
use App\Modules\WorkerAccess\Support\PortalNoticeSender;
use Carbon\CarbonImmutable;
use Database\Factories\Tenancy\TenantChannelFactory;
use Database\Factories\Tenancy\TenantNoticeTopicFactory;
use Database\Factories\WorkerAccess\NoticeMuteFactory;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;

mutates(PortalNoticeSender::class, PortalNoticeLinks::class, AnnounceUndeliveredNotice::class, SentNotice::class);

/*
 * A notice of the portal (an answer, a reminder) always goes by mail, which the module that sends it writes; this decides apart
 * whether it also goes by WhatsApp (decision 1): topic, mute, template and the 80 % of the month. Only ids and the template's words travel.
 */

beforeEach(function (): void {
    CarbonImmutable::setTestNow('2026-11-16 15:00:00');
    config(['whatsapp.enabled' => true, 'whatsapp.paused' => false, 'messaging.recipient_keys' => [1 => base64_encode('a-key')],
        'billing.versions.v2.plans.cumplimiento.quotas.whatsapp' => 100, 'whatsapp.templates.enabled' => ['leave_decision_v1']]);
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

it('queues the WhatsApp of a notice and holds one message of the month', function (): void {
    Log::spy();

    resolve(PortalNotices::class)->send(leaveNotice($this->ana->id));

    $delivery = Delivery::query()->sole();
    $notice = SentNotice::query()->sole();
    expect($delivery->channel)->toBe('whatsapp')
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

it('skips a second WhatsApp of the same notice within 15 minutes, holding nothing more of the month', function (): void {
    resolve(PortalNotices::class)->send(leaveNotice($this->ana->id));
    $this->travel(14)->minutes();
    $this->travel(59)->seconds();
    Log::spy();

    resolve(PortalNotices::class)->send(leaveNotice($this->ana->id));

    expect(SentNotice::query()->count())->toBe(1)->and(Delivery::query()->count())->toBe(1)
        ->and(UsageCounter::query()->where('tenant_id', $this->tenant->id)->where('meter', 'whatsapp')->value('reserved'))->toBe(1);
    Log::shouldHaveReceived('info')->with('worker_access.notice_whatsapp_skipped', ['template' => 'leave_decision_v1', 'reason' => 'duplicate'])->once();
});

it('sends the same notice again once 15 minutes passed, or for another subject, template or person', function (): void {
    config(['whatsapp.templates.enabled' => ['leave_decision_v1', 'attendance_dispute_answered_v1']]);
    $bea = Employee::factory()->create(['tenant_id' => $this->tenant->id, 'mobile' => '+528186875768']);
    resolve(PortalNotices::class)->send(leaveNotice($this->ana->id));

    resolve(PortalNotices::class)->send(leaveNotice($this->ana->id, 'another'));
    resolve(PortalNotices::class)->send(leaveNotice($bea->id));
    resolve(PortalNotices::class)->send(new PortalNotice('attendance_dispute_answered_v1', $this->ana->id, 'attendance.device.week.show', ['Acme'], 'the-request'));
    $this->travel(15)->minutes();
    resolve(PortalNotices::class)->send(leaveNotice($this->ana->id));

    expect(SentNotice::query()->count())->toBe(5);
});

it('queues the WhatsApp of a notice whatever channel the company put first', function (): void {
    TenantChannel::query()->withoutGlobalScopes()->where('tenant_id', $this->tenant->id)->update(['preference' => Illuminate\Support\Facades\DB::raw("case channel when 'mail' then 1 else 2 end")]);
    app()->forgetScopedInstances();

    resolve(PortalNotices::class)->send(leaveNotice($this->ana->id));

    expect(Delivery::query()->sole()->channel)->toBe('whatsapp')
        ->and(SentNotice::query()->count())->toBe(1);
});

it('skips the WhatsApp of a muted topic and logs why', function (): void {
    NoticeMuteFactory::new()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'topic' => NoticeTopic::Leave]);
    Log::spy();

    resolve(PortalNotices::class)->send(leaveNotice($this->ana->id));

    expect(Delivery::query()->count())->toBe(0)->and(SentNotice::query()->count())->toBe(0);
    Log::shouldHaveReceived('info')->with('worker_access.notice_whatsapp_skipped', ['template' => 'leave_decision_v1', 'reason' => 'muted'])->once();
});

it('skips only the topic the person muted', function (): void {
    NoticeMuteFactory::new()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'topic' => NoticeTopic::Attendance]);

    resolve(PortalNotices::class)->send(leaveNotice($this->ana->id));

    expect(SentNotice::query()->count())->toBe(1);
});

it('sends a mandatory notice to a person who muted its topic', function (): void {
    config(['whatsapp.templates.enabled' => ['attendance_dispute_answered_v1']]);
    NoticeMuteFactory::new()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'topic' => NoticeTopic::Attendance]);

    resolve(PortalNotices::class)->send(new PortalNotice('attendance_dispute_answered_v1', $this->ana->id, 'attendance.device.week.show', ['Acme'], 'the-week'));

    expect(whatsAppNotices())->toBe([['attendance_dispute_answered_v1', $this->ana->id, ['Acme']]]);
});

it('ignores a mute once the company no longer lets people mute the topic', function (): void {
    NoticeMuteFactory::new()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'topic' => NoticeTopic::Leave]);
    TenantNoticeTopicFactory::new()->create(['tenant_id' => $this->tenant->id, 'topic' => NoticeTopic::Leave, 'whatsapp_enabled' => true, 'person_can_mute' => false]);

    resolve(PortalNotices::class)->send(leaveNotice($this->ana->id));

    expect(SentNotice::query()->count())->toBe(1)->and(Delivery::query()->count())->toBe(1);
});

it('skips a topic the company turned off', function (): void {
    TenantNoticeTopicFactory::new()->create(['tenant_id' => $this->tenant->id, 'topic' => NoticeTopic::Leave, 'whatsapp_enabled' => false, 'person_can_mute' => true]);
    Log::spy();

    resolve(PortalNotices::class)->send(leaveNotice($this->ana->id));

    expect(Delivery::query()->count())->toBe(0)->and(SentNotice::query()->count())->toBe(0);
    Log::shouldHaveReceived('info')->with('worker_access.notice_whatsapp_skipped', ['template' => 'leave_decision_v1', 'reason' => 'closed'])->once();
});

it('skips at 80 % of the month', function (): void {
    resolve(WhatsAppQuota::class)->reserve(80);
    Log::spy();

    resolve(PortalNotices::class)->send(leaveNotice($this->ana->id));

    expect(SentNotice::query()->count())->toBe(0)
        ->and(UsageCounter::query()->where('tenant_id', $this->tenant->id)->where('meter', 'whatsapp')->value('reserved'))->toBe(80);
    Log::shouldHaveReceived('info')->with('worker_access.notice_whatsapp_skipped', ['template' => 'leave_decision_v1', 'reason' => 'quota'])->once();
});

it('sends just below 80 % of the month', function (): void {
    resolve(WhatsAppQuota::class)->reserve(79);

    resolve(PortalNotices::class)->send(leaveNotice($this->ana->id));

    expect(SentNotice::query()->count())->toBe(1)
        ->and(UsageCounter::query()->where('tenant_id', $this->tenant->id)->where('meter', 'whatsapp')->value('reserved'))->toBe(80);
});

it('sends no WhatsApp and says why when the company cannot reach the person there', function (Closure $prepare, string $reason): void {
    $id = $prepare($this);
    Log::spy();

    resolve(PortalNotices::class)->send(leaveNotice($id));

    expect(Delivery::query()->count())->toBe(0)->and(SentNotice::query()->count())->toBe(0);
    Log::shouldHaveReceived('info')->with('worker_access.notice_whatsapp_skipped', ['template' => 'leave_decision_v1', 'reason' => $reason])->once();
})->with([
    'no mobile' => [function ($test): string {
        $test->ana->update(['mobile' => null]);

        return $test->ana->id;
    }, 'closed'],
    'WhatsApp off in the company' => [function ($test): string {
        TenantChannel::query()->withoutGlobalScopes()->where('tenant_id', $test->tenant->id)->where('channel', 'whatsapp')->update(['enabled' => false]);

        return $test->ana->id;
    }, 'closed'],
    'WhatsApp off in the deployment' => [function ($test): string {
        config(['whatsapp.enabled' => false]);

        return $test->ana->id;
    }, 'closed'],
    'the template is not approved' => [function ($test): string {
        config(['whatsapp.templates.enabled' => []]);

        return $test->ana->id;
    }, 'template_disabled'],
    'no WhatsApp left this month' => [function ($test): string {
        config(['billing.versions.v2.plans.cumplimiento.quotas.whatsapp' => 0]);

        return $test->ana->id;
    }, 'quota'],
    'left' => [function ($test): string {
        $test->ana->update(['deactivated_at' => now()]);

        return $test->ana->id;
    }, 'inactive'],
    'unknown' => [fn (): string => (string) Str::uuid(), 'inactive'],
]);

it('logs and sends nothing when the person cannot be reached', function (): void {
    $this->ana->update(['mobile' => null, 'email' => null]);
    Log::spy();

    resolve(PortalNotices::class)->send(leaveNotice($this->ana->id));

    expect(Delivery::query()->count())->toBe(0)->and(SentNotice::query()->count())->toBe(0);
    Log::shouldHaveReceived('info')->with('worker_access.notice_whatsapp_skipped', ['template' => 'leave_decision_v1', 'reason' => 'closed'])->once();
});

it('never logs the mobile', function (): void {
    Log::spy();
    resolve(PortalNotices::class)->send(leaveNotice($this->ana->id));
    $this->ana->update(['deactivated_at' => now()]);
    resolve(PortalNotices::class)->send(leaveNotice($this->ana->id));

    Log::shouldNotHaveReceived('info', [Mockery::any(), Mockery::on(fn (mixed $context): bool => str_contains((string) json_encode($context), '8186875767') || str_contains((string) json_encode($context), $this->ana->id))]);
});

it('tells whether a person is reached by WhatsApp by the same rules, holding nothing of the month', function (Closure $prepare, bool $reached): void {
    $prepare($this);

    expect(resolve(PortalNotices::class)->reachesByWhatsApp($this->ana->id, $this->ana->mobile, 'leave_decision_v1'))->toBe($reached)
        ->and(UsageCounter::query()->where('tenant_id', $this->tenant->id)->where('meter', 'whatsapp')->value('reserved') ?? 0)->toBe(0);
})->with([
    'reached' => [fn () => null, true],
    'no mobile' => [fn ($test) => $test->ana->mobile = null, false],
    'template not approved' => [fn () => config(['whatsapp.templates.enabled' => []]), false],
    'topic off' => [fn ($test) => TenantNoticeTopicFactory::new()->create(['tenant_id' => $test->tenant->id, 'topic' => NoticeTopic::Leave, 'whatsapp_enabled' => false]), false],
    'muted' => [fn ($test) => NoticeMuteFactory::new()->create(['tenant_id' => $test->tenant->id, 'employee_id' => $test->ana->id, 'topic' => NoticeTopic::Leave]), false],
    'no WhatsApp left this month: the quota is held when it is sent' => [fn () => config(['billing.versions.v2.plans.cumplimiento.quotas.whatsapp' => 0]), true],
]);

it('tells that a person who left or does not exist is not reached by WhatsApp, as send() does', function (): void {
    $this->ana->update(['deactivated_at' => now()]);

    expect(resolve(PortalNotices::class)->reachesByWhatsApp($this->ana->id, $this->ana->mobile, 'leave_decision_v1'))->toBeFalse()
        ->and(resolve(PortalNotices::class)->reachesByWhatsApp((string) Str::uuid(), '+528186875767', 'leave_decision_v1'))->toBeFalse();
});

it('reads the company\'s topics once for a whole send to many people', function (): void {
    $topicQueries = fn (): int => collect(Illuminate\Support\Facades\DB::getQueryLog())->filter(fn (array $query): bool => str_contains($query['query'], 'company_notice_topics'))->count();
    $notices = resolve(PortalNotices::class);
    Illuminate\Support\Facades\DB::enableQueryLog();
    $notices->reachesByWhatsApp($this->ana->id, $this->ana->mobile, 'leave_decision_v1');
    $first = $topicQueries();

    $notices->reachesByWhatsApp($this->ana->id, $this->ana->mobile, 'leave_decision_v1');
    $notices->send(leaveNotice($this->ana->id));

    expect($first)->toBeGreaterThan(0)->and($topicQueries())->toBe($first);
});

it('reads the company\'s topics afresh in the next job', function (): void {
    $topic = TenantNoticeTopicFactory::new()->create(['tenant_id' => $this->tenant->id, 'topic' => NoticeTopic::Leave, 'person_can_mute' => false]);
    NoticeMuteFactory::new()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'topic' => NoticeTopic::Leave]);
    expect(resolve(PortalNotices::class)->reachesByWhatsApp($this->ana->id, $this->ana->mobile, 'leave_decision_v1'))->toBeTrue();

    $topic->update(['person_can_mute' => true]);
    app()->forgetScopedInstances();

    expect(resolve(PortalNotices::class)->reachesByWhatsApp($this->ana->id, $this->ana->mobile, 'leave_decision_v1'))->toBeFalse();
});

it('writes by WhatsApp in the demo too, as its invitations do', function (): void {
    noticeCompany($this, demo: true);

    resolve(PortalNotices::class)->send(leaveNotice($this->ana->id));

    expect(Delivery::query()->count())->toBe(1);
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

it('only logs a notice the WhatsApp could not deliver: its mail already went', function (FailureCause $cause): void {
    Log::spy();
    resolve(PortalNotices::class)->send(leaveNotice($this->ana->id));
    $notice = SentNotice::query()->sole();
    workIn(Tenant::factory()->create());

    (new AnnounceUndeliveredNotice)->handle(failedNotice($notice, $cause));

    Log::shouldHaveReceived('info')->withArgs(fn (string $event, array $context = []): bool => $event === 'worker_access.notice_undelivered' && $context === ['notice_id' => $notice->id, 'cause' => $cause->value]);
})->with([FailureCause::NoWhatsappAccount, FailureCause::Paused, FailureCause::SpamLimited, FailureCause::EcosystemBlocked, FailureCause::UnknownError, FailureCause::OptedOut, FailureCause::InvitationClosed]);

it('logs nothing when the message is not a notice or the notice is gone', function (Closure $event): void {
    resolve(PortalNotices::class)->send(leaveNotice($this->ana->id));
    $notice = SentNotice::query()->sole();
    Log::spy();

    (new AnnounceUndeliveredNotice)->handle($event($this, $notice));

    Log::shouldNotHaveReceived('info');
})->with([
    'an invitation' => [fn ($test, SentNotice $notice): WhatsAppMessageFailed => new WhatsAppMessageFailed((string) Str::uuid(), $test->tenant->id, CarbonImmutable::now(), new InvitationReference(InvitationReference::CAMPAIGN_PARTICIPANT, $notice->id, InvitationReference::CAMPAIGN, $notice->id), FailureCause::NoWhatsappAccount)],
    'a notice that is gone' => [fn ($test, SentNotice $notice): WhatsAppMessageFailed => failedNotice(tap($notice->replicate(), fn (SentNotice $gone) => $gone->id = (string) Str::uuid()), FailureCause::NoWhatsappAccount)],
]);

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
