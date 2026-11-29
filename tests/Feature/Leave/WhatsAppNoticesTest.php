<?php

declare(strict_types=1);

use App\Modules\Leave\Jobs\RequestDecided;
use App\Modules\Leave\Listeners\MailUndeliveredNotice;
use App\Modules\Leave\Models\LeaveRequest;
use App\Modules\Leave\Notifications\RequestDecided as DecidedMail;
use App\Modules\Organization\Models\Employee;
use App\Modules\WorkerAccess\Events\PortalNoticeUndelivered;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;

mutates(RequestDecided::class, MailUndeliveredNotice::class);

/*
 * The notices of vacations reach the person through the channel the company put first for them: by WhatsApp, a notice with no
 * detail whose button opens their vacations; by mail, the email as always. A WhatsApp that fails for good becomes the email.
 */

beforeEach(function (): void {
    $this->travelTo('2026-11-02 18:00:00');
    workIn($this->tenant = whatsAppFirstCompany(['trade_name' => 'Autopartes Demo', 'slug' => 'autopartes']));
    $this->boss = Employee::factory()->create(['tenant_id' => $this->tenant->id, 'email' => 'beto@autopartes.test', 'mobile' => '+528186875760']);
    $this->ana = Employee::factory()->reportingTo($this->boss)->create(['email' => 'ana@autopartes.test', 'mobile' => '+528186875767']);
    $this->request = LeaveRequest::factory()->approved()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'approver_employee_id' => $this->boss->id, 'starts_on' => '2026-11-16', 'ends_on' => '2026-11-20']);
    Notification::fake();
    Queue::fake();
});

it('tells the person their request was answered by WhatsApp, with the day it starts and no detail', function (): void {
    app()->call([new RequestDecided($this->tenant->id, $this->request->id), 'handle']);

    expect(whatsAppNotices())->toBe([['leave_decision_v1', $this->ana->id, ['Autopartes Demo', 'lunes 16 de noviembre']]])
        ->and(App\Modules\WorkerAccess\Models\SentNotice::query()->sole()->route_name)->toBe('portal.vacations.show')
        ->and(App\Modules\WorkerAccess\Models\SentNotice::query()->sole()->subject_id)->toBe($this->request->id);
    Notification::assertSentOnDemand(App\Modules\WorkerAccess\Notifications\PortalNoticeMessage::class);
    Notification::assertSentOnDemandTimes(DecidedMail::class, 0);
});

it('mails the person who has no mobile, as always', function (): void {
    $this->ana->update(['mobile' => null]);

    app()->call([new RequestDecided($this->tenant->id, $this->request->id), 'handle']);

    expect(whatsAppNotices())->toBe([]);
    Notification::assertSentOnDemand(DecidedMail::class, fn (DecidedMail $mail, array $channels, object $notifiable): bool => $notifiable->routes['mail'] === 'ana@autopartes.test');
});

it('mails the answer when its WhatsApp could not be delivered', function (): void {
    (new MailUndeliveredNotice)->handle(new PortalNoticeUndelivered($this->tenant->id, 'leave_decision_v1', $this->request->id, $this->ana->id));

    Queue::assertPushed(RequestDecided::class, fn (RequestDecided $job): bool => $job->tenantId === $this->tenant->id && $job->requestId === $this->request->id && $job->mailOnly);
    app()->call([new RequestDecided($this->tenant->id, $this->request->id, mailOnly: true), 'handle']);

    expect(whatsAppNotices())->toBe([]);
    Notification::assertSentOnDemandTimes(DecidedMail::class, 1);
});

it('leaves the notices of other modules to them', function (): void {
    (new MailUndeliveredNotice)->handle(new PortalNoticeUndelivered($this->tenant->id, 'telework_invite_v1', $this->request->id, $this->ana->id));

    Queue::assertNothingPushed();
});
