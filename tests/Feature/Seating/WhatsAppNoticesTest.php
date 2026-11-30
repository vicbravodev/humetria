<?php

declare(strict_types=1);

use App\Modules\Organization\Models\Employee;
use App\Modules\Seating\Actions\RequestAcknowledgmentsForCenter;
use App\Modules\Seating\Jobs\SendRisksToConfirm;
use App\Modules\Seating\Jobs\SendStandingQuestions;
use App\Modules\Seating\Listeners\MailUndeliveredNotice;
use App\Modules\Seating\Models\PersonInput;
use App\Modules\Seating\Models\RiskAcknowledgment;
use App\Modules\Seating\Models\RiskAssessment;
use App\Modules\Seating\Models\StandingPosition;
use App\Modules\Seating\Notifications\RisksToConfirm;
use App\Modules\Seating\Notifications\StandingQuestions;
use App\Modules\Tenancy\Models\WorkCenter;
use App\Modules\WorkerAccess\Events\PortalNoticeUndelivered;
use App\Modules\WorkerAccess\Models\SentNotice;
use App\Modules\WorkerAccess\Notifications\PortalNoticeMessage;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;

mutates(SendRisksToConfirm::class, SendStandingQuestions::class, MailUndeliveredNotice::class);

/*
 * The notices of Ley Silla reach the person through the channel the company put first for them: by WhatsApp, a notice with no
 * detail whose button opens their Ley Silla page; by mail, the email as always. A WhatsApp that fails becomes the email.
 */

beforeEach(function (): void {
    $this->travelTo('2026-03-02 15:00:00');
    workIn($this->tenant = whatsAppFirstCompany(['trade_name' => 'Autopartes Demo', 'slug' => 'autopartes']));
    $this->center = WorkCenter::factory()->for($this->tenant)->create();
    $this->position = StandingPosition::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->center->id]);
    $this->ana = Employee::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->center->id, 'email' => 'ana@autopartes.test', 'mobile' => '+528186875767']);
    Notification::fake();
    Queue::fake();
});

function seatingAssessment(bool $signed): RiskAssessment
{
    $factory = $signed ? RiskAssessment::factory()->signed() : RiskAssessment::factory();

    return $factory->create(['tenant_id' => test()->tenant->id, 'employee_id' => test()->ana->id, 'position_id' => test()->position->id, 'work_center_id' => test()->center->id]);
}

it('tells the person their signed assessment waits for their confirmation by WhatsApp, with no detail', function (): void {
    $signed = seatingAssessment(true);

    app()->call([new SendRisksToConfirm($this->tenant->id, $this->ana->id), 'handle']);

    expect(whatsAppNotices())->toBe([['seating_risks_v1', $this->ana->id, ['Autopartes Demo']]])
        ->and(SentNotice::query()->sole()->route_name)->toBe('portal.seating.show')
        ->and(SentNotice::query()->sole()->subject_id)->toBe($signed->id);
    Notification::assertSentOnDemand(PortalNoticeMessage::class);
    Notification::assertSentOnDemandTimes(RisksToConfirm::class, 0);
});

it('mails the assessment to who has no mobile, as always, and tells nobody once it was confirmed', function (): void {
    $signed = seatingAssessment(true);
    $this->ana->update(['mobile' => null]);

    app()->call([new SendRisksToConfirm($this->tenant->id, $this->ana->id), 'handle']);
    RiskAcknowledgment::factory()->create(['tenant_id' => $this->tenant->id, 'assessment_id' => $signed->id, 'employee_id' => $this->ana->id]);
    $this->ana->update(['mobile' => '+528186875767']);
    app()->call([new SendRisksToConfirm($this->tenant->id, $this->ana->id), 'handle']);

    expect(whatsAppNotices())->toBe([]);
    Notification::assertSentOnDemandTimes(RisksToConfirm::class, 1);
    Notification::assertSentOnDemand(RisksToConfirm::class, fn (RisksToConfirm $mail, array $channels, object $notifiable): bool => $notifiable->routes['mail'] === 'ana@autopartes.test');
});

it('mails the assessment when its WhatsApp could not be delivered, past the lock of the notice that sent it', function (): void {
    $signed = seatingAssessment(true);

    (new MailUndeliveredNotice)->handle(new PortalNoticeUndelivered($this->tenant->id, 'seating_risks_v1', $signed->id, $this->ana->id));

    Queue::assertPushed(SendRisksToConfirm::class, fn (SendRisksToConfirm $job): bool => $job->tenantId === $this->tenant->id && $job->employeeId === $this->ana->id && $job->mailOnly
        && $job->uniqueId() !== (new SendRisksToConfirm($this->tenant->id, $this->ana->id))->uniqueId());
    app()->call([new SendRisksToConfirm($this->tenant->id, $this->ana->id, mailOnly: true), 'handle']);

    expect(whatsAppNotices())->toBe([]);
    Notification::assertSentOnDemandTimes(RisksToConfirm::class, 1);
});

it('asks the person the questions of their assessment by WhatsApp, with no detail', function (): void {
    $draft = seatingAssessment(false);

    app()->call([new SendStandingQuestions($this->tenant->id, $this->ana->id), 'handle']);

    expect(whatsAppNotices())->toBe([['seating_questions_v1', $this->ana->id, ['Autopartes Demo']]])
        ->and(SentNotice::query()->sole()->route_name)->toBe('portal.seating.show')
        ->and(SentNotice::query()->sole()->subject_id)->toBe($draft->id);
    Notification::assertSentOnDemandTimes(StandingQuestions::class, 0);
});

it('mails the questions to who has no mobile, as always, and asks nobody who already answered', function (): void {
    seatingAssessment(false);
    $this->ana->update(['mobile' => null]);

    app()->call([new SendStandingQuestions($this->tenant->id, $this->ana->id), 'handle']);
    PersonInput::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'submitted_at' => now()]);
    $this->ana->update(['mobile' => '+528186875767']);
    app()->call([new SendStandingQuestions($this->tenant->id, $this->ana->id), 'handle']);

    expect(whatsAppNotices())->toBe([]);
    Notification::assertSentOnDemandTimes(StandingQuestions::class, 1);
    Notification::assertSentOnDemand(StandingQuestions::class, fn (StandingQuestions $mail, array $channels, object $notifiable): bool => $notifiable->routes['mail'] === 'ana@autopartes.test');
});

it('mails the questions when their WhatsApp could not be delivered, past the lock of the notice that sent them', function (): void {
    $draft = seatingAssessment(false);

    (new MailUndeliveredNotice)->handle(new PortalNoticeUndelivered($this->tenant->id, 'seating_questions_v1', $draft->id, $this->ana->id));

    Queue::assertPushed(SendStandingQuestions::class, fn (SendStandingQuestions $job): bool => $job->tenantId === $this->tenant->id && $job->employeeId === $this->ana->id && $job->mailOnly
        && $job->uniqueId() !== (new SendStandingQuestions($this->tenant->id, $this->ana->id))->uniqueId());
    app()->call([new SendStandingQuestions($this->tenant->id, $this->ana->id, mailOnly: true), 'handle']);

    expect(whatsAppNotices())->toBe([]);
    Notification::assertSentOnDemandTimes(StandingQuestions::class, 1);
});

it('logs the questions as sent only when an email goes, not to a person with no channel', function (): void {
    seatingAssessment(false);
    $this->ana->update(['mobile' => null, 'email' => null]);
    Illuminate\Support\Facades\Log::spy();

    app()->call([new SendStandingQuestions($this->tenant->id, $this->ana->id), 'handle']);

    Notification::assertNothingSent();
    Illuminate\Support\Facades\Log::shouldNotHaveReceived('info', fn (string $message): bool => $message === 'seating.standing_questions_sent');
});

it('leaves the notices of other modules to them', function (): void {
    (new MailUndeliveredNotice)->handle(new PortalNoticeUndelivered($this->tenant->id, 'leave_decision_v1', $this->ana->id, $this->ana->id));

    Queue::assertNothingPushed();
});

it('asks a center by WhatsApp who has only a mobile, holds the mail only for who goes by mail, and counts who the company cannot reach', function (): void {
    $people = ['mobile only' => [null, '+528186875768'], 'both' => ['beto@autopartes.test', '+528186875769'], 'mail only' => ['carla@autopartes.test', null], 'neither' => [null, null]];
    $ids = [];

    foreach ($people as $who => [$email, $mobile]) {
        $person = Employee::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->center->id, 'area_id' => $this->ana->area_id, 'email' => $email, 'mobile' => $mobile]);
        RiskAssessment::factory()->signed()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $person->id, 'position_id' => $this->position->id, 'work_center_id' => $this->center->id]);
        $ids[$who] = $person->id;
    }

    expect(resolve(RequestAcknowledgmentsForCenter::class)->handle($this->center->id))->toBe(['queued' => 3, 'withoutEmail' => 1]);

    foreach (['mobile only', 'both', 'mail only'] as $who) {
        Queue::assertPushed(SendRisksToConfirm::class, fn (SendRisksToConfirm $job): bool => $job->employeeId === $ids[$who]);
    }
    Queue::assertNotPushed(SendRisksToConfirm::class, fn (SendRisksToConfirm $job): bool => $job->employeeId === $ids['neither']);
    expect(App\Modules\Billing\Models\UsageCounter::query()->where('meter', 'email_campaign')->sole()->reserved)->toBe(1);
});
