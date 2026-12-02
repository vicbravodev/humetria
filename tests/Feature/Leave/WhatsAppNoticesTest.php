<?php

declare(strict_types=1);

use App\Modules\Leave\Jobs\RequestDecided;
use App\Modules\Leave\Jobs\RequestToDecide;
use App\Modules\Leave\Models\LeaveRequest;
use App\Modules\Leave\Notifications\RequestDecided as DecidedMail;
use App\Modules\Leave\Notifications\RequestToDecide as ToDecideMail;
use App\Modules\Organization\Models\Employee;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;

mutates(RequestDecided::class, RequestToDecide::class);

/*
 * The notices of vacations reach the person by mail, as always, and also by WhatsApp when the company reaches them there
 * (decision 1): a notice with no detail whose button opens their vacations. A WhatsApp that fails for good asks nothing more.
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
    Notification::assertSentOnDemandTimes(DecidedMail::class, 1);
});

it('mails the person who has no mobile, as always', function (): void {
    $this->ana->update(['mobile' => null]);

    app()->call([new RequestDecided($this->tenant->id, $this->request->id), 'handle']);

    expect(whatsAppNotices())->toBe([]);
    Notification::assertSentOnDemand(DecidedMail::class, fn (DecidedMail $mail, array $channels, object $notifiable): bool => $notifiable->routes['mail'] === 'ana@autopartes.test');
});

it('a failed WhatsApp mails nothing more: the mail already went (RequestDecided)', function (): void {
    app()->call([new RequestDecided($this->tenant->id, $this->request->id), 'handle']);
    failWhatsAppNotices();

    Queue::assertNotPushed(RequestDecided::class);
    expect(whatsAppNotices())->toHaveCount(1);
    Notification::assertSentOnDemandTimes(DecidedMail::class, 1);
});

it('tells the manager a request is theirs to answer by WhatsApp, with no detail', function (): void {
    $this->request->update(['status' => App\Modules\Leave\Enums\RequestStatus::Requested]);

    app()->call([new RequestToDecide($this->tenant->id, $this->request->id, $this->boss->id), 'handle']);

    expect(whatsAppNotices())->toBe([['leave_to_decide_v1', $this->boss->id, ['Autopartes Demo']]])
        ->and(App\Modules\WorkerAccess\Models\SentNotice::query()->sole()->route_name)->toBe('portal.vacations.team.show')
        ->and(App\Modules\WorkerAccess\Models\SentNotice::query()->sole()->subject_id)->toBe($this->request->id);
    Notification::assertSentOnDemandTimes(ToDecideMail::class, 1);
});

it('mails the manager who has no mobile, as always, and tells nobody of a request already answered', function (): void {
    $this->request->update(['status' => App\Modules\Leave\Enums\RequestStatus::Requested]);
    $this->boss->update(['mobile' => null]);

    app()->call([new RequestToDecide($this->tenant->id, $this->request->id, $this->boss->id), 'handle']);
    $this->request->update(['status' => App\Modules\Leave\Enums\RequestStatus::Approved]);
    app()->call([new RequestToDecide($this->tenant->id, $this->request->id, $this->boss->id), 'handle']);

    expect(whatsAppNotices())->toBe([]);
    Notification::assertSentOnDemandTimes(ToDecideMail::class, 1);
    Notification::assertSentOnDemand(ToDecideMail::class, fn (ToDecideMail $mail, array $channels, object $notifiable): bool => $notifiable->routes['mail'] === 'beto@autopartes.test');
});

it('a failed WhatsApp mails nothing more: the mail already went (RequestToDecide)', function (): void {
    $this->request->update(['status' => App\Modules\Leave\Enums\RequestStatus::Requested]);

    app()->call([new RequestToDecide($this->tenant->id, $this->request->id, $this->boss->id), 'handle']);
    failWhatsAppNotices();

    Queue::assertNotPushed(RequestToDecide::class);
    expect(whatsAppNotices())->toHaveCount(1);
    Notification::assertSentOnDemand(ToDecideMail::class, fn (ToDecideMail $mail, array $channels, object $notifiable): bool => $notifiable->routes['mail'] === 'beto@autopartes.test');
});

it('queues one WhatsApp when the mail fails and the job retries', function (): void {
    // The real mail channel, against a server that is not there: the mail goes first, so the WhatsApp is never reached.
    app()->forgetInstance(Illuminate\Notifications\ChannelManager::class);
    Notification::clearResolvedInstance(Illuminate\Notifications\ChannelManager::class);
    config(['mail.default' => 'smtp', 'mail.mailers.smtp.host' => '127.0.0.1', 'mail.mailers.smtp.port' => 1, 'mail.mailers.smtp.timeout' => 1]);
    $job = new RequestDecided($this->tenant->id, $this->request->id);

    expect(fn () => app()->call([$job, 'handle']))->toThrow(Symfony\Component\Mailer\Exception\TransportException::class)
        ->and(whatsAppNotices())->toBe([]);

    // The mail server is back by the retry.
    Notification::fake();
    app()->call([$job, 'handle']);

    expect(whatsAppNotices())->toHaveCount(1);
    Notification::assertSentOnDemandTimes(DecidedMail::class, 1);
});

it('mails nobody who left', function (): void {
    $this->ana->update(['deactivated_at' => now()]);

    app()->call([new RequestDecided($this->tenant->id, $this->request->id), 'handle']);

    expect(whatsAppNotices())->toBe([]);
    Notification::assertNothingSent();
});
