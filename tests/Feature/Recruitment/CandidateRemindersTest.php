<?php

declare(strict_types=1);

use App\Modules\Organization\Models\Employee;
use App\Modules\Recruitment\Actions\EnsureRecruitmentDefaults;
use App\Modules\Recruitment\Actions\RemindExpiringOffers;
use App\Modules\Recruitment\Actions\RemindInterviews;
use App\Modules\Recruitment\Actions\RescheduleInterview;
use App\Modules\Recruitment\Data\InterviewSlot;
use App\Modules\Recruitment\Enums\ConsentPurpose;
use App\Modules\Recruitment\Enums\Disposition;
use App\Modules\Recruitment\Enums\OfferStatus;
use App\Modules\Recruitment\Jobs\SendInterviewReminder;
use App\Modules\Recruitment\Jobs\SendOfferExpiring;
use App\Modules\Recruitment\Models\Application;
use App\Modules\Recruitment\Models\Candidate;
use App\Modules\Recruitment\Models\CandidateConsent;
use App\Modules\Recruitment\Models\Interview;
use App\Modules\Recruitment\Models\Offer;
use App\Modules\Recruitment\Models\SentCandidateNotice;
use App\Modules\Recruitment\Models\Vacancy;
use App\Modules\Recruitment\Notifications\InterviewReminder;
use App\Modules\Recruitment\Notifications\OfferExpiring;
use App\Modules\Tenancy\Contracts\CompanyModules;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;

mutates(RemindInterviews::class, RemindExpiringOffers::class, SendInterviewReminder::class, SendOfferExpiring::class, InterviewReminder::class, OfferExpiring::class);

/*
 * The daily reminders to a candidate (criterio C-20): at 08:00 in Mexico City, each interview of tomorrow not cancelled; at
 * 08:05, each offer sent that runs out within 2 business days. Once each, by mail and by WhatsApp. Tuesday 2026-12-01 to
 * Tuesday 2026-12-08 has no holiday.
 */

/** A moment on Mexico City's clock, in UTC as the app keeps it. */
function recruitmentMexico(string $moment): CarbonImmutable
{
    return CarbonImmutable::parse($moment, 'America/Mexico_City')->utc();
}

function remindInterviewsOn(string $day): int
{
    test()->travelTo(recruitmentMexico("{$day} 08:00"));

    return resolve(RemindInterviews::class)->handle();
}

function remindOffersOn(string $day): int
{
    test()->travelTo(recruitmentMexico("{$day} 08:05"));

    return resolve(RemindExpiringOffers::class)->handle();
}

function reminderInterview(Application $application, string $startsAt, array $attributes = []): Interview
{
    $starts = recruitmentMexico($startsAt);

    return Interview::factory()->create(['tenant_id' => $application->tenant_id, 'application_id' => $application->id, 'starts_at' => $starts, 'ends_at' => $starts->addHour(), ...$attributes]);
}

function reminderOffer(Application $application, string $expiresAt, array $attributes = []): Offer
{
    return Offer::factory()->sent()->create(['tenant_id' => $application->tenant_id, 'application_id' => $application->id, 'expires_at' => recruitmentMexico($expiresAt), ...$attributes]);
}

/** @return list<array{string, list<string>}> */
function reminderNotices(): array
{
    return SentCandidateNotice::query()->orderBy('created_at')->get()->map(fn (SentCandidateNotice $notice): array => [$notice->template, $notice->parameters])->all();
}

beforeEach(function (): void {
    // Every date of this file is fixed, so the clock is too; the tests of the daily run travel from here.
    $this->travelTo(recruitmentMexico('2026-12-01 09:00'));
    workIn($this->tenant = whatsAppFirstCompany(['trade_name' => 'Acme', 'slug' => 'acme']));
    config(['whatsapp.templates.enabled' => ['interview_reminder_v1', 'offer_expiring_v1']]);
    resolve(EnsureRecruitmentDefaults::class)->handle();
    $this->candidate = Candidate::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'Rogelio Cantú', 'email' => 'rogelio@correo.test', 'mobile' => '+528112345678']);
    CandidateConsent::factory()->create(['tenant_id' => $this->tenant->id, 'candidate_id' => $this->candidate->id, 'purpose' => ConsentPurpose::WhatsApp]);
    $vacancy = Vacancy::factory()->create(['tenant_id' => $this->tenant->id, 'title' => 'Técnico electricista']);
    $this->application = Application::factory()->create(['tenant_id' => $this->tenant->id, 'candidate_id' => $this->candidate->id, 'vacancy_id' => $vacancy->id]);
    Notification::fake();
    Queue::fake();
});

it('reminds the interviews of tomorrow on the company\'s clock, not today\'s, the day after\'s nor a cancelled one', function (): void {
    $morning = reminderInterview($this->application, '2026-12-02 10:00');
    // Already Thursday in UTC.
    $night = reminderInterview($this->application, '2026-12-02 23:30');
    reminderInterview($this->application, '2026-12-01 18:00');
    reminderInterview($this->application, '2026-12-03 00:30');
    reminderInterview($this->application, '2026-12-02 12:00', ['cancelled_at' => now()]);
    Log::spy();

    expect(remindInterviewsOn('2026-12-01'))->toBe(2);

    expect(Queue::pushed(SendInterviewReminder::class)->map(fn (SendInterviewReminder $job): array => [$job->tenantId, $job->interviewId])->sort()->values()->all())
        ->toBe(collect([[$this->tenant->id, $morning->id], [$this->tenant->id, $night->id]])->sort()->values()->all())
        ->and($morning->fresh()?->reminded_at?->equalTo(recruitmentMexico('2026-12-01 08:00')))->toBeTrue();
    Log::shouldHaveReceived('info')->with('recruitment.interviews_reminded', ['reminded' => 2])->once();
});

it('reminds no interview twice when it runs twice the same day', function (): void {
    reminderInterview($this->application, '2026-12-02 10:00');

    remindInterviewsOn('2026-12-01');

    expect(remindInterviewsOn('2026-12-01'))->toBe(0);
    Queue::assertPushed(SendInterviewReminder::class, 1);
});

it('reminds again an interview moved to tomorrow after its reminder', function (): void {
    $interview = reminderInterview($this->application, '2026-12-02 10:00');
    remindInterviewsOn('2026-12-01');

    resolve(RescheduleInterview::class)->handle($interview->fresh() ?? $interview, new InterviewSlot(recruitmentMexico('2026-12-03 10:00'), recruitmentMexico('2026-12-03 11:00'), 'Planta', null), 1);

    expect($interview->fresh()?->reminded_at)->toBeNull()
        ->and(remindInterviewsOn('2026-12-02'))->toBe(1);
    Queue::assertPushed(SendInterviewReminder::class, 2);
});

it('reminds the offers that run out within 2 business days, not in 1 nor in 3, nor one answered', function (): void {
    $due = reminderOffer($this->application, '2026-12-03 18:00');
    $other = Application::factory()->create(['tenant_id' => $this->tenant->id]);
    reminderOffer($other, '2026-12-04 09:00');
    reminderOffer(Application::factory()->create(['tenant_id' => $this->tenant->id]), '2026-12-02 18:00');
    reminderOffer(Application::factory()->create(['tenant_id' => $this->tenant->id]), '2026-12-03 12:00', ['status' => OfferStatus::Accepted, 'answered_at' => now()]);
    Log::spy();

    expect(remindOffersOn('2026-12-01'))->toBe(1);

    Queue::assertPushed(SendOfferExpiring::class, fn (SendOfferExpiring $job): bool => $job->tenantId === $this->tenant->id && $job->offerId === $due->id);
    Queue::assertPushed(SendOfferExpiring::class, 1);
    expect($due->fresh()?->expiry_reminded_at?->equalTo(recruitmentMexico('2026-12-01 08:05')))->toBeTrue();
    Log::shouldHaveReceived('info')->with('recruitment.offers_reminded', ['reminded' => 1])->once();
});

it('reminds on Thursday the offers that run out on the weekend and on Monday, and none twice', function (): void {
    reminderOffer($this->application, '2026-12-05 12:00');
    reminderOffer(Application::factory()->create(['tenant_id' => $this->tenant->id]), '2026-12-07 23:30');
    reminderOffer(Application::factory()->create(['tenant_id' => $this->tenant->id]), '2026-12-08 09:00');

    expect(remindOffersOn('2026-12-03'))->toBe(2)
        ->and(remindOffersOn('2026-12-03'))->toBe(0)
        ->and(remindOffersOn('2026-12-04'))->toBe(1);
});

it('reminds nothing in a company without Reclutamiento', function (): void {
    reminderInterview($this->application, '2026-12-02 10:00');
    reminderOffer($this->application, '2026-12-03 18:00');
    resolve(CompanyModules::class)->syncPlan($this->tenant->id, ['vacations'], recruitmentMexico('2026-11-01 00:00'));

    expect(remindInterviewsOn('2026-12-01'))->toBe(0)
        ->and(remindOffersOn('2026-12-01'))->toBe(0);
});

/** An application of the demo company, which writes by WhatsApp like Acme and has Reclutamiento. */
function demoApplication(): Application
{
    workIn($demo = whatsAppFirstCompany(['trade_name' => 'Demo', 'slug' => 'demo', 'is_demo' => true]));
    $application = Application::factory()->create(['tenant_id' => $demo->id]);
    workIn(test()->tenant);

    return $application;
}

it('reminds no interview of the demo company', function (): void {
    $ours = reminderInterview($this->application, '2026-12-02 10:00');
    reminderInterview(demoApplication(), '2026-12-02 10:00');

    expect(remindInterviewsOn('2026-12-01'))->toBe(1);
    Queue::assertPushed(SendInterviewReminder::class, fn (SendInterviewReminder $job): bool => $job->interviewId === $ours->id);
});

it('reminds no offer of the demo company', function (): void {
    $ours = reminderOffer($this->application, '2026-12-03 18:00');
    reminderOffer(demoApplication(), '2026-12-03 18:00');

    expect(remindOffersOn('2026-12-01'))->toBe(1);
    Queue::assertPushed(SendOfferExpiring::class, fn (SendOfferExpiring $job): bool => $job->offerId === $ours->id);
});

it('tells the candidate by mail and WhatsApp of the interview of tomorrow, with its hour', function (): void {
    $interview = reminderInterview($this->application, '2026-12-02 09:05', ['reminded_at' => now(), 'location' => 'Planta Apodaca']);

    app()->call([new SendInterviewReminder($this->tenant->id, $interview->id), 'handle']);

    expect(reminderNotices())->toBe([['interview_reminder_v1', ['Técnico electricista', 'Acme', '9:05']]]);
    Notification::assertSentOnDemand(InterviewReminder::class, function (InterviewReminder $mail, array $channels, AnonymousNotifiable $notifiable): bool {
        $message = $mail->toMail($notifiable);
        $html = (string) $message->render();

        return $notifiable->routes['mail'] === 'rogelio@correo.test'
            && $message->subject === 'Recordatorio: su entrevista para Técnico electricista es mañana'
            && str_contains($html, 'Hola, Rogelio Cantú')
            && str_contains($html, 'Le recordamos su entrevista para Técnico electricista en Acme mañana a las 9:05.')
            && str_contains($html, 'Dónde: Planta Apodaca.');
    });
});

it('reminds nothing of an interview cancelled or moved since, nor to a candidate out of the process', function (Closure $state): void {
    $interview = reminderInterview($this->application, '2026-12-02 10:00', ['reminded_at' => now()]);
    $state($this, $interview);

    app()->call([new SendInterviewReminder($this->tenant->id, $interview->id), 'handle']);

    expect(reminderNotices())->toBe([]);
    Notification::assertNothingSent();
})->with([
    'cancelled' => [fn ($test, Interview $interview) => $interview->update(['cancelled_at' => now()])],
    'moved' => [fn ($test, Interview $interview) => $interview->update(['reminded_at' => null])],
    'rejected' => [fn ($test) => $test->application->update(['disposition' => Disposition::Rejected, 'disposed_at' => now()])],
    'blocked' => [fn ($test) => $test->candidate->update(['blocked_at' => now()])],
    'gone' => [fn ($test, Interview $interview) => $interview->delete()],
]);

it('tells the candidate by mail and WhatsApp the day their offer runs out', function (): void {
    // 05:00 UTC is still Thursday night in Mexico City.
    $offer = reminderOffer($this->application, '2026-12-03 23:00', ['expiry_reminded_at' => now()]);

    app()->call([new SendOfferExpiring($this->tenant->id, $offer->id), 'handle']);

    expect(reminderNotices())->toBe([['offer_expiring_v1', ['Técnico electricista', 'Acme', 'jueves 3 de diciembre']]]);
    Notification::assertSentOnDemand(OfferExpiring::class, function (OfferExpiring $mail, array $channels, AnonymousNotifiable $notifiable): bool {
        $message = $mail->toMail($notifiable);
        $html = (string) $message->render();

        return $notifiable->routes['mail'] === 'rogelio@correo.test'
            && $message->subject === 'Su propuesta para Técnico electricista vence pronto'
            && str_contains($html, 'Hola, Rogelio Cantú')
            && str_contains($html, 'Su propuesta para Técnico electricista en Acme vence el 3 de diciembre de 2026 a las 23:00. Puede responderla con su enlace.');
    });
});

it('reminds nothing of an offer answered, withdrawn or run out since, nor to a candidate out of the process', function (Closure $state): void {
    $offer = reminderOffer($this->application, '2026-12-03 18:00', ['expiry_reminded_at' => now()]);
    $state($this, $offer);

    app()->call([new SendOfferExpiring($this->tenant->id, $offer->id), 'handle']);

    expect(reminderNotices())->toBe([]);
    Notification::assertNothingSent();
})->with([
    'accepted' => [fn ($test, Offer $offer) => $offer->update(['status' => OfferStatus::Accepted, 'answered_at' => now()])],
    'withdrawn' => [fn ($test, Offer $offer) => $offer->update(['status' => OfferStatus::Withdrawn])],
    'run out' => [fn ($test, Offer $offer) => $offer->update(['expires_at' => now()->subMinute()])],
    'not marked' => [fn ($test, Offer $offer) => $offer->update(['expiry_reminded_at' => null])],
    'rejected' => [fn ($test) => $test->application->update(['disposition' => Disposition::Rejected, 'disposed_at' => now()])],
    'blocked' => [fn ($test) => $test->candidate->update(['blocked_at' => now()])],
    'internal, without an email' => [fn ($test) => $test->candidate->update(['email' => null, 'employee_id' => Employee::factory()->create(['tenant_id' => $test->tenant->id])->id])],
]);

it('runs the interviews at 08:00 and the offers at 08:05 in Mexico City, on one server and without overlapping', function (string $command, string $expression): void {
    $event = collect(app(Schedule::class)->events())->sole(fn (Event $event): bool => str_contains($event->command ?? '', $command));

    expect($event->expression)->toBe($expression)
        ->and($event->timezone)->toBe('America/Mexico_City')
        ->and($event->onOneServer)->toBeTrue()
        ->and($event->withoutOverlapping)->toBeTrue();
})->with([
    ['recruitment:remind-interviews', '0 8 * * *'],
    ['recruitment:remind-offers', '5 8 * * *'],
]);
