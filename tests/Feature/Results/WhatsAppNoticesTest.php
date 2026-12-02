<?php

declare(strict_types=1);

use App\Modules\Campaigns\Models\Campaign;
use App\Modules\Organization\Models\Employee;
use App\Modules\Responses\Models\TraumaScreening;
use App\Modules\Results\Enums\HowTold;
use App\Modules\Results\Jobs\SendSupportNotice;
use App\Modules\Results\Models\ScreeningReferral;
use App\Modules\Results\Notifications\SupportWaiting;
use App\Modules\Tenancy\Models\WorkCenter;
use App\Modules\WorkerAccess\Models\SentNotice;
use App\Modules\WorkerAccess\Notifications\PortalNoticeMessage;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;

mutates(SendSupportNotice::class);

/*
 * The message a channeled person has waiting in their portal (Guía I) reaches them by mail, as always, and also by WhatsApp when
 * the company reaches them there (decision 1): a notice that says only that something waits. A failed WhatsApp asks nothing more.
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
    Notification::assertSentOnDemandTimes(SupportWaiting::class, 1);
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

it('a failed WhatsApp mails nothing more: the mail already went', function (): void {
    app()->call([new SendSupportNotice($this->tenant->id, $this->referral->id), 'handle']);
    failWhatsAppNotices();

    Queue::assertNotPushed(SendSupportNotice::class);
    expect(whatsAppNotices())->toHaveCount(1);
    Notification::assertSentOnDemandTimes(SupportWaiting::class, 1);
});
