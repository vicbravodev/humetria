<?php

declare(strict_types=1);

use App\Modules\Organization\Models\Employee;
use App\Modules\Telework\Actions\RegisterAspirant;
use App\Modules\Telework\Actions\RequestAcknowledgements;
use App\Modules\Telework\Data\AddressData;
use App\Modules\Telework\Jobs\SendNoticeAnswer;
use App\Modules\Telework\Jobs\SendPortalInvitation;
use App\Modules\Telework\Jobs\SendPortalReminder;
use App\Modules\Telework\Listeners\MailUndeliveredNotice;
use App\Modules\Telework\Notifications\NoticeAnswered;
use App\Modules\Telework\Notifications\PortalInvitation;
use App\Modules\Telework\Notifications\PortalReminder;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;
use App\Modules\WorkerAccess\Events\PortalNoticeUndelivered;
use App\Modules\WorkerAccess\Models\SentNotice;
use App\Modules\WorkerAccess\Notifications\PortalNoticeMessage;
use Database\Factories\Telework\ChecklistFactory;
use Database\Factories\Telework\EquipmentItemFactory;
use Database\Factories\Telework\TeleworkDocumentFactory;
use Database\Factories\Telework\TeleworkerFactory;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;

mutates(SendPortalInvitation::class, SendPortalReminder::class, SendNoticeAnswer::class, MailUndeliveredNotice::class);

/*
 * The notices of telework reach the person through the channel the company put first for them: by WhatsApp, a notice with no
 * detail whose button opens their telework pages; by mail, the email as always. A WhatsApp that fails becomes the email.
 */

beforeEach(function (): void {
    workIn($this->tenant = whatsAppFirstCompany(['trade_name' => 'Autopartes Demo', 'slug' => 'autopartes']));
    $this->center = WorkCenter::factory()->for($this->tenant)->create();
    $this->ana = Employee::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->center->id, 'email' => 'ana@autopartes.test', 'mobile' => '+528186875767']);
    Notification::fake();
    Queue::fake();
});

it('invites a new teleworker to their checklist by WhatsApp, with no detail', function (): void {
    app()->call([new SendPortalInvitation($this->tenant->id, $this->ana->id), 'handle']);

    expect(whatsAppNotices())->toBe([['telework_invite_v1', $this->ana->id, ['Autopartes Demo']]])
        ->and(SentNotice::query()->sole()->route_name)->toBe('portal.telework.show')
        ->and(SentNotice::query()->sole()->subject_id)->toBe($this->ana->id);
    Notification::assertSentOnDemand(PortalNoticeMessage::class);
    Notification::assertSentOnDemandTimes(PortalInvitation::class, 0);
});

it('mails the invitation to who has no mobile, as always, and to nobody in a blocked company', function (): void {
    $this->ana->update(['mobile' => null]);

    app()->call([new SendPortalInvitation($this->tenant->id, $this->ana->id), 'handle']);
    Tenant::query()->whereKey($this->tenant->id)->update(suspension());
    $this->ana->update(['mobile' => '+528186875767']);
    app()->call([new SendPortalInvitation($this->tenant->id, $this->ana->id), 'handle']);

    expect(whatsAppNotices())->toBe([]);
    Notification::assertSentOnDemandTimes(PortalInvitation::class, 1);
    Notification::assertSentOnDemand(PortalInvitation::class, fn (PortalInvitation $mail, array $channels, object $notifiable): bool => $notifiable->routes['mail'] === 'ana@autopartes.test');
});

it('mails the invitation when its WhatsApp could not be delivered', function (): void {
    (new MailUndeliveredNotice)->handle(new PortalNoticeUndelivered($this->tenant->id, 'telework_invite_v1', $this->ana->id, $this->ana->id));

    Queue::assertPushed(SendPortalInvitation::class, fn (SendPortalInvitation $job): bool => $job->tenantId === $this->tenant->id && $job->employeeId === $this->ana->id && $job->mailOnly);
    app()->call([new SendPortalInvitation($this->tenant->id, $this->ana->id, mailOnly: true), 'handle']);

    expect(whatsAppNotices())->toBe([]);
    Notification::assertSentOnDemandTimes(PortalInvitation::class, 1);
});

/** Something waiting for Ana in her telework pages: equipment to confirm. */
function teleworkPending(): void
{
    $teleworker = TeleworkerFactory::new()->active()->create(['tenant_id' => test()->tenant->id, 'employee_id' => test()->ana->id, 'work_center_id' => test()->center->id]);
    EquipmentItemFactory::new()->create(['tenant_id' => test()->tenant->id, 'teleworker_id' => $teleworker->id]);
}

it('reminds the person of what waits in their telework pages by WhatsApp, with no detail', function (): void {
    teleworkPending();

    app()->call([new SendPortalReminder($this->tenant->id, $this->ana->id, null), 'handle']);

    expect(whatsAppNotices())->toBe([['telework_reminder_v1', $this->ana->id, ['Autopartes Demo']]])
        ->and(SentNotice::query()->sole()->route_name)->toBe('portal.telework.show')
        ->and(SentNotice::query()->sole()->subject_id)->toBe($this->ana->id);
    Notification::assertSentOnDemandTimes(PortalReminder::class, 0);
});

it('mails the reminder to who has no mobile, as always, and reminds nobody with nothing pending', function (): void {
    app()->call([new SendPortalReminder($this->tenant->id, $this->ana->id, null), 'handle']);
    teleworkPending();
    $this->ana->update(['mobile' => null]);
    app()->call([new SendPortalReminder($this->tenant->id, $this->ana->id, null), 'handle']);

    expect(whatsAppNotices())->toBe([]);
    Notification::assertSentOnDemandTimes(PortalReminder::class, 1);
    Notification::assertSentOnDemand(PortalReminder::class, fn (PortalReminder $mail, array $channels, object $notifiable): bool => $notifiable->routes['mail'] === 'ana@autopartes.test');
});

it('mails the reminder when its WhatsApp could not be delivered, past the lock of the reminder that sent it', function (): void {
    teleworkPending();

    (new MailUndeliveredNotice)->handle(new PortalNoticeUndelivered($this->tenant->id, 'telework_reminder_v1', $this->ana->id, $this->ana->id));

    Queue::assertPushed(SendPortalReminder::class, fn (SendPortalReminder $job): bool => $job->tenantId === $this->tenant->id && $job->employeeId === $this->ana->id && $job->userId === null && $job->mailOnly
        && $job->uniqueId() !== (new SendPortalReminder($this->tenant->id, $this->ana->id, null))->uniqueId());
    app()->call([new SendPortalReminder($this->tenant->id, $this->ana->id, null, mailOnly: true), 'handle']);

    expect(whatsAppNotices())->toBe([]);
    Notification::assertSentOnDemandTimes(PortalReminder::class, 1);
});

it('tells the person their notice was answered by WhatsApp, with no detail', function (): void {
    $teleworker = TeleworkerFactory::new()->active()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'work_center_id' => $this->center->id]);

    app()->call([new SendNoticeAnswer($this->tenant->id, $teleworker->id), 'handle']);

    expect(whatsAppNotices())->toBe([['telework_answered_v1', $this->ana->id, ['Autopartes Demo']]])
        ->and(SentNotice::query()->sole()->route_name)->toBe('portal.notices.show')
        ->and(SentNotice::query()->sole()->subject_id)->toBe($teleworker->id);
    Notification::assertSentOnDemandTimes(NoticeAnswered::class, 0);
});

it('mails the answer to who has no mobile, as always, and to nobody who left', function (): void {
    $teleworker = TeleworkerFactory::new()->active()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'work_center_id' => $this->center->id]);
    $this->ana->update(['mobile' => null]);

    app()->call([new SendNoticeAnswer($this->tenant->id, $teleworker->id), 'handle']);
    $this->ana->update(['mobile' => '+528186875767', 'deactivated_at' => now()]);
    app()->call([new SendNoticeAnswer($this->tenant->id, $teleworker->id, mailOnly: true), 'handle']);

    expect(whatsAppNotices())->toBe([]);
    Notification::assertSentOnDemandTimes(NoticeAnswered::class, 1);
    Notification::assertSentOnDemand(NoticeAnswered::class, fn (NoticeAnswered $mail, array $channels, object $notifiable): bool => $notifiable->routes['mail'] === 'ana@autopartes.test');
});

it('mails the answer when its WhatsApp could not be delivered', function (): void {
    $teleworker = TeleworkerFactory::new()->active()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'work_center_id' => $this->center->id]);

    (new MailUndeliveredNotice)->handle(new PortalNoticeUndelivered($this->tenant->id, 'telework_answered_v1', $teleworker->id, $this->ana->id));

    Queue::assertPushed(SendNoticeAnswer::class, fn (SendNoticeAnswer $job): bool => $job->tenantId === $this->tenant->id && $job->teleworkerId === $teleworker->id && $job->mailOnly);
    app()->call([new SendNoticeAnswer($this->tenant->id, $teleworker->id, mailOnly: true), 'handle']);

    expect(whatsAppNotices())->toBe([]);
    Notification::assertSentOnDemandTimes(NoticeAnswered::class, 1);
});

it('leaves the notices of other modules to them', function (): void {
    (new MailUndeliveredNotice)->handle(new PortalNoticeUndelivered($this->tenant->id, 'leave_decision_v1', $this->ana->id, $this->ana->id));

    Queue::assertNothingPushed();
});

/** A person of the center with only the data given: `$email` and `$mobile` each or none. */
function teleworkPerson(object $test, ?string $email, ?string $mobile): Employee
{
    return Employee::factory()->create(['tenant_id' => $test->tenant->id, 'work_center_id' => $test->center->id, 'area_id' => $test->ana->area_id, 'email' => $email, 'mobile' => $mobile]);
}

it('asks by WhatsApp who has only a mobile to acknowledge a document, and holds the mail only for who goes by mail', function (): void {
    $this->ana->update(['email' => null]);
    $both = teleworkPerson($this, 'beto@autopartes.test', '+528186875769');
    $mailOnly = teleworkPerson($this, 'carla@autopartes.test', null);
    $neither = teleworkPerson($this, null, null);
    $document = TeleworkDocumentFactory::new()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->center->id]);

    expect(resolve(RequestAcknowledgements::class)->handle([$document->id]))->toBe(4);

    Queue::assertPushed(SendPortalReminder::class, 3);
    foreach ([$this->ana, $both, $mailOnly] as $person) {
        Queue::assertPushed(SendPortalReminder::class, fn (SendPortalReminder $job): bool => $job->employeeId === $person->id);
    }
    Queue::assertNotPushed(SendPortalReminder::class, fn (SendPortalReminder $job): bool => $job->employeeId === $neither->id);
    expect(App\Modules\Billing\Models\UsageCounter::query()->where('meter', 'email_campaign')->sole()->reserved)->toBe(1);
});

it('still asks by WhatsApp when the mail quota runs out: only who goes by mail is withheld', function (): void {
    teleworkPerson($this, 'carla@autopartes.test', null);
    teleworkPerson($this, 'dora@autopartes.test', null);
    $document = TeleworkDocumentFactory::new()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->center->id]);
    // The plan of the company, with room for one campaign email this month.
    config(['billing.versions.v2.plans.cumplimiento.quotas.email_minimum' => 1, 'billing.versions.v2.plans.cumplimiento.quotas.email_per_seat' => 0]);
    Log::spy();

    resolve(RequestAcknowledgements::class)->handle([$document->id]);

    Queue::assertPushed(SendPortalReminder::class, 1);
    Queue::assertPushed(SendPortalReminder::class, fn (SendPortalReminder $job): bool => $job->employeeId === $this->ana->id);
    Log::shouldHaveReceived('info')->with('telework.acknowledgement_mail_withheld', ['document_ids' => [$document->id], 'employees' => 2, 'users' => 0])->once();
});

it('invites a new teleworker who has only a mobile, for the job to send by WhatsApp', function (): void {
    $this->ana->update(['email' => null]);
    ChecklistFactory::new()->published()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->center->id]);

    resolve(RegisterAspirant::class)->handle($this->ana->id, 50, [new AddressData('Calle Hidalgo', '45', null, 'Centro', '76000', 'Querétaro', 'QUE')], memberOf($this->tenant, App\Modules\Tenancy\Enums\TenantRole::Hr)->id);

    Queue::assertPushed(SendPortalInvitation::class, fn (SendPortalInvitation $job): bool => $job->tenantId === $this->tenant->id && $job->employeeId === $this->ana->id && ! $job->mailOnly);
});

it('invites nobody the company cannot reach: no email and no mobile', function (): void {
    $this->ana->update(['email' => null, 'mobile' => null]);
    ChecklistFactory::new()->published()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->center->id]);

    resolve(RegisterAspirant::class)->handle($this->ana->id, 50, [new AddressData('Calle Hidalgo', '45', null, 'Centro', '76000', 'Querétaro', 'QUE')], memberOf($this->tenant, App\Modules\Tenancy\Enums\TenantRole::Hr)->id);

    Queue::assertNotPushed(SendPortalInvitation::class);
});
