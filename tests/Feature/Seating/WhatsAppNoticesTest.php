<?php

declare(strict_types=1);

use App\Modules\Organization\Models\Employee;
use App\Modules\Seating\Actions\RequestAcknowledgmentsForCenter;
use App\Modules\Seating\Jobs\SendRisksToConfirm;
use App\Modules\Seating\Jobs\SendStandingQuestions;
use App\Modules\Seating\Models\PersonInput;
use App\Modules\Seating\Models\RiskAcknowledgment;
use App\Modules\Seating\Models\RiskAssessment;
use App\Modules\Seating\Models\StandingPosition;
use App\Modules\Seating\Notifications\RisksToConfirm;
use App\Modules\Seating\Notifications\StandingQuestions;
use App\Modules\Tenancy\Models\WorkCenter;
use App\Modules\WorkerAccess\Models\SentNotice;
use App\Modules\WorkerAccess\Notifications\PortalNoticeMessage;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;

mutates(SendRisksToConfirm::class, SendStandingQuestions::class);

/*
 * The notices of Ley Silla reach the person by mail, as always, and also by WhatsApp when the company reaches them there
 * (decision 1): a notice with no detail whose button opens their Ley Silla page. A failed WhatsApp asks nothing more.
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
    Notification::assertSentOnDemandTimes(RisksToConfirm::class, 1);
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

it('a failed WhatsApp mails nothing more: the mail already went (SendRisksToConfirm)', function (): void {
    $signed = seatingAssessment(true);

    app()->call([new SendRisksToConfirm($this->tenant->id, $this->ana->id), 'handle']);
    failWhatsAppNotices();

    Queue::assertNotPushed(SendRisksToConfirm::class);
    expect(whatsAppNotices())->toHaveCount(1);
    Notification::assertSentOnDemandTimes(RisksToConfirm::class, 1);
});

it('asks the person the questions of their assessment by WhatsApp, with no detail', function (): void {
    $draft = seatingAssessment(false);

    app()->call([new SendStandingQuestions($this->tenant->id, $this->ana->id), 'handle']);

    expect(whatsAppNotices())->toBe([['seating_questions_v1', $this->ana->id, ['Autopartes Demo']]])
        ->and(SentNotice::query()->sole()->route_name)->toBe('portal.seating.show')
        ->and(SentNotice::query()->sole()->subject_id)->toBe($draft->id);
    Notification::assertSentOnDemandTimes(StandingQuestions::class, 1);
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

it('a failed WhatsApp mails nothing more: the mail already went (SendStandingQuestions)', function (): void {
    $draft = seatingAssessment(false);

    app()->call([new SendStandingQuestions($this->tenant->id, $this->ana->id), 'handle']);
    failWhatsAppNotices();

    Queue::assertNotPushed(SendStandingQuestions::class);
    expect(whatsAppNotices())->toHaveCount(1);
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

// Decision 1: everyone with an address is mailed, so the quota holds them all, also who goes by WhatsApp too.
it('asks a center by WhatsApp who has only a mobile, holds the mail for everyone with an address, and counts who the company cannot reach', function (): void {
    $people = ['mobile only' => [null, '+528186875768'], 'both' => ['beto@autopartes.test', '+528186875769'], 'mail only' => ['carla@autopartes.test', null], 'neither' => [null, null]];
    $ids = [];

    foreach ($people as $who => [$email, $mobile]) {
        $person = Employee::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->center->id, 'area_id' => $this->ana->area_id, 'email' => $email, 'mobile' => $mobile]);
        RiskAssessment::factory()->signed()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $person->id, 'position_id' => $this->position->id, 'work_center_id' => $this->center->id]);
        $ids[$who] = $person->id;
    }

    expect(resolve(RequestAcknowledgmentsForCenter::class)->handle($this->center->id))->toBe(['queued' => 3, 'withoutEmail' => 1, 'mailWithheld' => false]);

    foreach (['mobile only', 'both', 'mail only'] as $who) {
        Queue::assertPushed(SendRisksToConfirm::class, fn (SendRisksToConfirm $job): bool => $job->employeeId === $ids[$who]);
    }
    Queue::assertNotPushed(SendRisksToConfirm::class, fn (SendRisksToConfirm $job): bool => $job->employeeId === $ids['neither']);
    expect(App\Modules\Billing\Models\UsageCounter::query()->where('meter', 'email_campaign')->sole()->reserved)->toBe(2);
});

// Amendment (a) of the spec: when the mail quota runs out, the WhatsApp of the risks goes anyway; only the mail is withheld.
it('still writes by WhatsApp, without the mail, when the mail quota runs out; who has only an address gets nothing', function (): void {
    $people = ['mobile only' => [null, '+528186875768'], 'both' => ['beto@autopartes.test', '+528186875769'], 'mail only' => ['carla@autopartes.test', null]];
    $ids = [];

    foreach ($people as $who => [$email, $mobile]) {
        $person = Employee::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->center->id, 'area_id' => $this->ana->area_id, 'email' => $email, 'mobile' => $mobile]);
        RiskAssessment::factory()->signed()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $person->id, 'position_id' => $this->position->id, 'work_center_id' => $this->center->id]);
        $ids[$who] = $person->id;
    }

    // The plan of the company, with room for one campaign email this month.
    config(['billing.versions.v2.plans.cumplimiento.quotas.email_minimum' => 1, 'billing.versions.v2.plans.cumplimiento.quotas.email_per_seat' => 0]);
    Illuminate\Support\Facades\Log::spy();

    expect(resolve(RequestAcknowledgmentsForCenter::class)->handle($this->center->id))->toBe(['queued' => 2, 'withoutEmail' => 0, 'mailWithheld' => true]);

    Queue::assertPushed(SendRisksToConfirm::class, 2);
    foreach (['mobile only', 'both'] as $who) {
        Queue::assertPushed(SendRisksToConfirm::class, fn (SendRisksToConfirm $job): bool => $job->employeeId === $ids[$who] && ! $job->mail);
    }
    Illuminate\Support\Facades\Log::shouldHaveReceived('info')->with('seating.acknowledgment_mail_withheld', ['work_center_id' => $this->center->id, 'employees' => 2])->once();
});

it('tells RH how many people it reached by any channel, who it could not, and when the mail was withheld', function (bool $withheld, string $toast): void {
    foreach ([[null, '+528186875768'], ['beto@autopartes.test', '+528186875769'], ['carla@autopartes.test', null], [null, null]] as [$email, $mobile]) {
        $person = Employee::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->center->id, 'area_id' => $this->ana->area_id, 'email' => $email, 'mobile' => $mobile]);
        RiskAssessment::factory()->signed()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $person->id, 'position_id' => $this->position->id, 'work_center_id' => $this->center->id]);
    }

    if ($withheld) {
        config(['billing.versions.v2.plans.cumplimiento.quotas.email_minimum' => 1, 'billing.versions.v2.plans.cumplimiento.quotas.email_per_seat' => 0]);
    }

    $this->actingAs(memberOf($this->tenant, App\Modules\Tenancy\Enums\TenantRole::Hr))
        ->post(route('tenant.seating.acknowledgments.batch', [$this->tenant, $this->center->id]))
        ->assertRedirect()
        ->assertInertiaFlash('toast.message', $toast);
})->with([
    'mail sent' => [false, 'Avisamos a 3 personas. 1 personas no reciben correo ni WhatsApp: ábreles su página desde su evaluación.'],
    'mail withheld' => [true, 'Avisamos a 2 personas. 1 personas no reciben correo ni WhatsApp: ábreles su página desde su evaluación. El correo se retuvo: se acabó el cupo del mes.'],
]);

it('sends the WhatsApp of the risks and no mail when it goes without mail', function (): void {
    seatingAssessment(signed: true);

    app()->call([new SendRisksToConfirm($this->tenant->id, $this->ana->id, false), 'handle']);

    expect(whatsAppNotices())->toHaveCount(1);
    Notification::assertSentOnDemandTimes(RisksToConfirm::class, 0);
});

it('queues the risks with mail though one without mail waits for the same person, and keeps one of each', function (): void {
    foreach ([false, false, true, true] as $mail) {
        SendRisksToConfirm::dispatch($this->tenant->id, $this->ana->id, $mail);
    }

    Queue::assertPushed(SendRisksToConfirm::class, 2);
    Queue::assertPushed(SendRisksToConfirm::class, fn (SendRisksToConfirm $job): bool => $job->mail && $job->uniqueId() === "{$this->tenant->id}:{$this->ana->id}");
    Queue::assertPushed(SendRisksToConfirm::class, fn (SendRisksToConfirm $job): bool => ! $job->mail && $job->uniqueId() === "{$this->tenant->id}:{$this->ana->id}:nomail");
});
