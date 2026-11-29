<?php

declare(strict_types=1);

use App\Modules\Organization\Models\Employee;
use App\Modules\Telework\Jobs\SendPortalInvitation;
use App\Modules\Telework\Listeners\MailUndeliveredNotice;
use App\Modules\Telework\Notifications\PortalInvitation;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;
use App\Modules\WorkerAccess\Events\PortalNoticeUndelivered;
use App\Modules\WorkerAccess\Models\SentNotice;
use App\Modules\WorkerAccess\Notifications\PortalNoticeMessage;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;

mutates(SendPortalInvitation::class, MailUndeliveredNotice::class);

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

it('leaves the notices of other modules to them', function (): void {
    (new MailUndeliveredNotice)->handle(new PortalNoticeUndelivered($this->tenant->id, 'leave_decision_v1', $this->ana->id, $this->ana->id));

    Queue::assertNothingPushed();
});
