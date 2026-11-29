<?php

declare(strict_types=1);

use App\Modules\Campaigns\Models\Campaign;
use App\Modules\Organization\Models\Employee;
use App\Modules\Responses\Models\TraumaScreening;
use App\Modules\Results\Enums\HowTold;
use App\Modules\Results\Jobs\SendSupportNotice;
use App\Modules\Results\Listeners\MailUndeliveredNotice;
use App\Modules\Results\Models\ScreeningReferral;
use App\Modules\Results\Notifications\SupportWaiting;
use App\Modules\Tenancy\Models\WorkCenter;
use App\Modules\WorkerAccess\Events\PortalNoticeUndelivered;
use App\Modules\WorkerAccess\Models\SentNotice;
use App\Modules\WorkerAccess\Notifications\PortalNoticeMessage;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;

mutates(SendSupportNotice::class, MailUndeliveredNotice::class);

/*
 * The message a channeled person has waiting in their portal (Guía I) reaches them through the channel the company put first for
 * them: by WhatsApp, a notice that says only that something waits; by mail, the email as always. A WhatsApp that fails becomes it.
 */

beforeEach(function (): void {
    workIn($this->tenant = whatsAppFirstCompany(['trade_name' => 'Autopartes Demo', 'slug' => 'autopartes']));
    $plant = WorkCenter::factory()->for($this->tenant)->create();
    $this->ana = Employee::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $plant->id, 'email' => 'ana@autopartes.test', 'mobile' => '+528186875767']);
    $campaign = Campaign::factory()->trauma()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $plant->id]);
    TraumaScreening::factory()->create(['campaign_id' => $campaign->id, 'employee_id' => $this->ana->id, 'requires_clinical_assessment' => true]);
    $this->referral = ScreeningReferral::factory()->create(['campaign_id' => $campaign->id, 'told' => HowTold::Portal]);
    Notification::fake();
    Queue::fake();
});

it('tells the person a message waits in their portal by WhatsApp, with nothing of what it is about', function (): void {
    app()->call([new SendSupportNotice($this->tenant->id, $this->referral->id), 'handle']);

    expect(whatsAppNotices())->toBe([['support_waiting_v1', $this->ana->id, ['Autopartes Demo']]])
        ->and(SentNotice::query()->sole()->route_name)->toBe('portal.support.show')
        ->and(SentNotice::query()->sole()->subject_id)->toBe($this->referral->id);
    Notification::assertSentOnDemand(PortalNoticeMessage::class);
    Notification::assertSentOnDemandTimes(SupportWaiting::class, 0);
});

it('mails who has no mobile, as always, and tells nobody who was told in person', function (): void {
    $this->ana->update(['mobile' => null]);

    app()->call([new SendSupportNotice($this->tenant->id, $this->referral->id), 'handle']);
    $this->referral->update(['told' => HowTold::InPerson]);
    $this->ana->update(['mobile' => '+528186875767']);
    app()->call([new SendSupportNotice($this->tenant->id, $this->referral->id), 'handle']);

    expect(whatsAppNotices())->toBe([]);
    Notification::assertSentOnDemandTimes(SupportWaiting::class, 1);
    Notification::assertSentOnDemand(SupportWaiting::class, fn (SupportWaiting $mail, array $channels, object $notifiable): bool => $notifiable->routes['mail'] === 'ana@autopartes.test');
});

it('mails the notice when its WhatsApp could not be delivered', function (): void {
    (new MailUndeliveredNotice)->handle(new PortalNoticeUndelivered($this->tenant->id, 'support_waiting_v1', $this->referral->id, $this->ana->id));

    Queue::assertPushed(SendSupportNotice::class, fn (SendSupportNotice $job): bool => $job->tenantId === $this->tenant->id && $job->referralId === $this->referral->id && $job->mailOnly);
    app()->call([new SendSupportNotice($this->tenant->id, $this->referral->id, mailOnly: true), 'handle']);

    expect(whatsAppNotices())->toBe([]);
    Notification::assertSentOnDemandTimes(SupportWaiting::class, 1);
});

it('leaves the notices of other modules to them', function (): void {
    (new MailUndeliveredNotice)->handle(new PortalNoticeUndelivered($this->tenant->id, 'leave_decision_v1', $this->referral->id, $this->ana->id));

    Queue::assertNothingPushed();
});
