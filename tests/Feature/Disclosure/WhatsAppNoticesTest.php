<?php

declare(strict_types=1);

use App\Modules\Disclosure\Actions\RequestAcknowledgments;
use App\Modules\Disclosure\Jobs\SendPolicyReminder;
use App\Modules\Disclosure\Listeners\MailUndeliveredNotice;
use App\Modules\Disclosure\Models\Acknowledgment;
use App\Modules\Disclosure\Models\Document;
use App\Modules\Disclosure\Models\DocumentCenter;
use App\Modules\Disclosure\Notifications\PolicyToConfirm;
use App\Modules\Organization\Models\Employee;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\WorkCenter;
use App\Modules\WorkerAccess\Events\PortalNoticeUndelivered;
use App\Modules\WorkerAccess\Models\SentNotice;
use App\Modules\WorkerAccess\Notifications\PortalNoticeMessage;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;

mutates(SendPolicyReminder::class, MailUndeliveredNotice::class);

/*
 * The policy waiting for a person's confirmation reaches them through the channel the company put first for them: by WhatsApp, a
 * notice with no detail whose button opens their policy page; by mail, the email as always. A WhatsApp that fails becomes the email.
 */

beforeEach(function (): void {
    workIn($this->tenant = whatsAppFirstCompany(['trade_name' => 'Autopartes Demo', 'slug' => 'autopartes']));
    $hr = memberOf($this->tenant, TenantRole::Hr);
    $this->plant = $plant = WorkCenter::factory()->for($this->tenant)->create();
    $this->ana = Employee::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $plant->id, 'email' => 'ana@autopartes.test', 'mobile' => '+528186875767']);
    $this->policy = $policy = Document::factory()->published()->policy()->create(['tenant_id' => $this->tenant->id, 'published_by' => $hr->id]);
    DocumentCenter::factory()->create(['tenant_id' => $this->tenant->id, 'document_id' => $policy->id, 'work_center_id' => $plant->id]);
    $this->pending = Acknowledgment::factory()->create(['tenant_id' => $this->tenant->id, 'document_id' => $policy->id, 'employee_id' => $this->ana->id]);
    Notification::fake();
    Queue::fake();
});

it('tells the person the policy waits for their confirmation by WhatsApp, with no detail', function (): void {
    app()->call([new SendPolicyReminder($this->tenant->id, $this->ana->id), 'handle']);

    expect(whatsAppNotices())->toBe([['policy_to_confirm_v1', $this->ana->id, ['Autopartes Demo']]])
        ->and(SentNotice::query()->sole()->route_name)->toBe('portal.policy.show')
        ->and(SentNotice::query()->sole()->subject_id)->toBe($this->pending->id);
    Notification::assertSentOnDemand(PortalNoticeMessage::class);
    Notification::assertSentOnDemandTimes(PolicyToConfirm::class, 0);
});

it('mails the person who has no mobile, as always, and tells nobody once it was confirmed', function (): void {
    $this->ana->update(['mobile' => null]);

    app()->call([new SendPolicyReminder($this->tenant->id, $this->ana->id), 'handle']);
    $this->pending->update(['channel' => 'portal', 'acknowledged_at' => now()]);
    $this->ana->update(['mobile' => '+528186875767']);
    app()->call([new SendPolicyReminder($this->tenant->id, $this->ana->id), 'handle']);

    expect(whatsAppNotices())->toBe([]);
    Notification::assertSentOnDemandTimes(PolicyToConfirm::class, 1);
    Notification::assertSentOnDemand(PolicyToConfirm::class, fn (PolicyToConfirm $mail, array $channels, object $notifiable): bool => $notifiable->routes['mail'] === 'ana@autopartes.test');
});

it('mails the policy when its WhatsApp could not be delivered, past the lock of the reminder that sent it', function (): void {
    (new MailUndeliveredNotice)->handle(new PortalNoticeUndelivered($this->tenant->id, 'policy_to_confirm_v1', $this->pending->id, $this->ana->id));

    Queue::assertPushed(SendPolicyReminder::class, fn (SendPolicyReminder $job): bool => $job->tenantId === $this->tenant->id && $job->employeeId === $this->ana->id && $job->mailOnly
        && $job->uniqueId() !== (new SendPolicyReminder($this->tenant->id, $this->ana->id))->uniqueId() && $job->delay === null);
    app()->call([new SendPolicyReminder($this->tenant->id, $this->ana->id, mailOnly: true), 'handle']);

    expect(whatsAppNotices())->toBe([]);
    Notification::assertSentOnDemandTimes(PolicyToConfirm::class, 1);
});

it('leaves the notices of other modules to them', function (): void {
    (new MailUndeliveredNotice)->handle(new PortalNoticeUndelivered($this->tenant->id, 'leave_decision_v1', $this->pending->id, $this->ana->id));

    Queue::assertNothingPushed();
});

/** A person of the plant with only the data given: `$email` and `$mobile` each or none. */
function policyPerson(object $test, ?string $email, ?string $mobile): Employee
{
    return Employee::factory()->create(['tenant_id' => $test->tenant->id, 'work_center_id' => $test->plant->id, 'area_id' => $test->ana->area_id, 'email' => $email, 'mobile' => $mobile]);
}

it('asks by WhatsApp who has only a mobile, and holds the mail only for who goes by mail', function (): void {
    $mobileOnly = policyPerson($this, null, '+528186875768');
    $both = policyPerson($this, 'beto@autopartes.test', '+528186875769');
    $mailOnly = policyPerson($this, 'carla@autopartes.test', null);
    $neither = policyPerson($this, null, null);

    expect(resolve(RequestAcknowledgments::class)->handle($this->policy->id))->toBe(4);

    Queue::assertPushed(SendPolicyReminder::class, 3);
    foreach ([$mobileOnly, $both, $mailOnly] as $person) {
        Queue::assertPushed(SendPolicyReminder::class, fn (SendPolicyReminder $job): bool => $job->employeeId === $person->id);
    }
    Queue::assertNotPushed(SendPolicyReminder::class, fn (SendPolicyReminder $job): bool => $job->employeeId === $neither->id);
    expect(App\Modules\Billing\Models\UsageCounter::query()->where('meter', 'email_campaign')->sole()->reserved)->toBe(1);
});

it('still asks by WhatsApp when the mail quota runs out: only who goes by mail is withheld', function (): void {
    $mobileOnly = policyPerson($this, null, '+528186875768');
    policyPerson($this, 'carla@autopartes.test', null);
    policyPerson($this, 'dora@autopartes.test', null);
    // The plan of the company, with room for one campaign email this month.
    config(['billing.versions.v2.plans.cumplimiento.quotas.email_minimum' => 1, 'billing.versions.v2.plans.cumplimiento.quotas.email_per_seat' => 0]);
    Log::spy();

    resolve(RequestAcknowledgments::class)->handle($this->policy->id);

    Queue::assertPushed(SendPolicyReminder::class, 1);
    Queue::assertPushed(SendPolicyReminder::class, fn (SendPolicyReminder $job): bool => $job->employeeId === $mobileOnly->id);
    Log::shouldHaveReceived('info')->with('disclosure.acknowledgment_mail_withheld', ['document_id' => $this->policy->id, 'employees' => 2])->once();
});
