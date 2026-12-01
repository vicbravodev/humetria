<?php

declare(strict_types=1);

use App\Models\AuditEntry;
use App\Modules\Organization\Models\Employee;
use App\Modules\Recruitment\Actions\CancelInterview;
use App\Modules\Recruitment\Actions\EnsureRecruitmentDefaults;
use App\Modules\Recruitment\Actions\RescheduleInterview;
use App\Modules\Recruitment\Actions\ScheduleInterview;
use App\Modules\Recruitment\Actions\SubmitScorecard;
use App\Modules\Recruitment\Contracts\RecruitmentStanding;
use App\Modules\Recruitment\Enums\Disposition;
use App\Modules\Recruitment\Enums\Recommendation;
use App\Modules\Recruitment\Enums\StageType;
use App\Modules\Recruitment\Jobs\SendInterviewCancellation;
use App\Modules\Recruitment\Jobs\SendInterviewInvitation;
use App\Modules\Recruitment\Models\Application;
use App\Modules\Recruitment\Models\Candidate;
use App\Modules\Recruitment\Models\HiringManager;
use App\Modules\Recruitment\Models\Interview;
use App\Modules\Recruitment\Models\PipelineStage;
use App\Modules\Recruitment\Models\Scorecard;
use App\Modules\Recruitment\Models\Vacancy;
use App\Modules\Recruitment\Models\VacancyInterviewer;
use App\Modules\Recruitment\Notifications\InterviewCancelled;
use App\Modules\Recruitment\Notifications\InterviewScheduled;
use App\Modules\Recruitment\Support\HiringPortalPage;
use App\Modules\Recruitment\Support\HiringScope;
use App\Modules\Recruitment\Support\InterviewData;
use App\Modules\Recruitment\Support\InterviewSlot;
use App\Modules\Recruitment\Support\ScorecardData;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Events\TransactionBeginning;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;

mutates(CancelInterview::class, SendInterviewCancellation::class, InterviewCancelled::class, App\Modules\Recruitment\Support\IcsInvite::class, App\Modules\Recruitment\Support\InterviewRecipients::class);

// «Cancelar entrevista» (C-19): the candidate hears by mail and WhatsApp, each interviewer by mail, and both mails carry the
// .ics that takes the event off their calendar. A cancelled interview no longer moves, nor counts anywhere.

beforeEach(function (): void {
    $this->travelTo('2026-11-27 18:00:00');
    Notification::fake();
    $this->a = Tenant::factory()->create(['slug' => 'acme', 'trade_name' => 'Aceros del Norte']);
    $this->actingAs($this->owner = memberOf($this->a, TenantRole::Owner));
    workIn($this->a);
    resolve(EnsureRecruitmentDefaults::class)->handle();
    $this->vacancy = Vacancy::factory()->open()->create(['tenant_id' => $this->a->id, 'title' => 'Técnico de mantenimiento eléctrico']);
    $this->stage = PipelineStage::factory()->create(['tenant_id' => $this->a->id, 'vacancy_id' => $this->vacancy->id, 'pipeline_template_id' => null, 'name' => 'Entrevista', 'type' => StageType::Interview, 'position' => 0]);
    $this->laura = memberOf($this->a, TenantRole::Recruiter);
    $this->laura->update(['name' => 'Laura Garza', 'email' => 'laura@acme.mx']);
    $this->boss = Employee::factory()->create(['tenant_id' => $this->a->id, 'name' => 'Jesús Treviño', 'email' => 'jesus@acme.mx']);
    HiringManager::factory()->create(['tenant_id' => $this->a->id, 'employee_id' => $this->boss->id]);
    $this->team = ["user:{$this->laura->id}", "employee:{$this->boss->id}"];
    foreach ($this->team as $key) {
        VacancyInterviewer::factory()->create(['tenant_id' => $this->a->id, 'vacancy_id' => $this->vacancy->id, 'interviewer_key' => $key]);
    }
    $this->candidate = Candidate::factory()->create(['tenant_id' => $this->a->id, 'name' => 'Óscar Medina Ruiz', 'email' => 'oscar@example.com']);
    $this->application = Application::factory()->create(['tenant_id' => $this->a->id, 'candidate_id' => $this->candidate->id, 'vacancy_id' => $this->vacancy->id, 'pipeline_stage_id' => $this->stage->id]);
    // The first of December, noon to one in the company's clock, at the plant.
    $this->interview = resolve(ScheduleInterview::class)->handle($this->application, new InterviewData($this->stage->id, new InterviewSlot(
        CarbonImmutable::parse('2026-12-01 18:00:00'), CarbonImmutable::parse('2026-12-01 19:00:00'), 'Av. Las Torres 1200', null), $this->team), $this->owner->id);
});

function cancelInterview(object $test, ?string $id = null): TestResponse
{
    return $test->from(route('tenant.recruitment.candidates.show', [$test->a, $test->candidate->id]))
        ->post(route('tenant.recruitment.applications.interviews.cancel', [$test->a, $id ?? $test->interview->id]));
}

function cancellationTo(string $email): InterviewCancelled
{
    return Notification::sent(new AnonymousNotifiable, InterviewCancelled::class, fn (InterviewCancelled $mail, array $channels, AnonymousNotifiable $to): bool => $to->routes['mail'] === $email)->sole();
}

it('cancels an interview and tells the candidate and each interviewer, with the ics that takes it off their calendar', function (): void {
    Log::spy();

    cancelInterview($this)->assertSessionHasNoErrors()->assertRedirect(route('tenant.recruitment.candidates.show', [$this->a, $this->candidate->id]));

    $interview = $this->interview->refresh();
    $toOscar = cancellationTo('oscar@example.com');
    $mail = $toOscar->toMail(new AnonymousNotifiable);
    $toLaura = cancellationTo('laura@acme.mx');
    expect($interview->cancelled_at?->toIso8601String())->toBe('2026-11-27T18:00:00+00:00')
        ->and($interview->sequence)->toBe(1)
        ->and(str_replace("\r\n ", '', $toOscar->ics))->toContain('METHOD:CANCEL', "UID:{$interview->id}@humetria", 'SEQUENCE:1', 'STATUS:CANCELLED', 'DTSTART:20261201T180000Z', 'mailto:oscar@example.com')
        ->and($toOscar->ics)->not->toContain('METHOD:REQUEST', 'STATUS:CONFIRMED')
        ->and($mail->rawAttachments[0]['options']['mime'])->toBe('text/calendar; method=CANCEL; charset=UTF-8')
        ->and($mail->subject)->toBe('Entrevista cancelada: Técnico de mantenimiento eléctrico')
        ->and($mail->introLines)->toContain('Aceros del Norte canceló su entrevista para Técnico de mantenimiento eléctrico. Le avisaremos si hay una nueva fecha.',
            'Cuándo: martes 1 de diciembre de 2026, de 12:00 a 13:00 (hora de la Ciudad de México).')
        ->and(str_replace("\r\n ", '', $toLaura->ics))->toBe(str_replace('mailto:oscar@example.com', 'mailto:laura@acme.mx', str_replace("\r\n ", '', $toOscar->ics)))
        ->and($toLaura->toMail(new AnonymousNotifiable)->subject)->toBe('Cancelada: entrevista con Óscar Medina Ruiz para Técnico de mantenimiento eléctrico')
        ->and($toLaura->toMail(new AnonymousNotifiable)->introLines)->toContain('Se canceló tu entrevista con Óscar Medina Ruiz para Técnico de mantenimiento eléctrico. El archivo adjunto la quita de tu calendario.')
        ->and(cancellationTo('jesus@acme.mx')->ics)->toContain('METHOD:CANCEL');
    Notification::assertSentOnDemandTimes(InterviewCancelled::class, 3);

    $entry = AuditEntry::query()->where('event', 'recruitment.interview_cancelled')->sole();
    expect($entry->subject_id)->toBe($interview->id)
        ->and($entry->actor_id)->toBe($this->owner->id)
        ->and($entry->metadata)->toBe(['application_id' => $this->application->id]);
    Log::shouldHaveReceived('info')->with('recruitment.interview_cancelled', ['interview_id' => $interview->id, 'application_id' => $this->application->id, 'by' => $this->owner->id])->once();
});

it('cancels once, and a cancelled interview no longer moves', function (): void {
    cancelInterview($this)->assertSessionHasNoErrors();

    cancelInterview($this)->assertSessionHasErrors(['interview' => 'Esta entrevista ya se canceló.']);
    $this->from('/')->put(route('tenant.recruitment.applications.interviews.update', [$this->a, $this->interview->id]), ['date' => '2026-12-02', 'starts' => '09:00', 'ends' => '10:00', 'location' => 'Planta'])
        ->assertSessionHasErrors(['date' => 'Esta entrevista se canceló: agenda una nueva.']);
    $this->postJson(route('tenant.recruitment.applications.interviews.cancel', [$this->a, $this->interview->id]))->assertUnprocessable();

    expect($this->interview->refresh()->sequence)->toBe(1);
    Notification::assertSentOnDemandTimes(InterviewCancelled::class, 3);
    Notification::assertSentOnDemandTimes(InterviewScheduled::class, 3);
});

it('does not cancel an interview that already has a scorecard sent: it took place', function (): void {
    Scorecard::factory()->create(['tenant_id' => $this->a->id, 'interview_id' => $this->interview->id, 'interviewer_key' => $this->team[0], 'submitted_at' => now()]);

    cancelInterview($this)->assertSessionHasErrors(['interview' => 'Esta entrevista ya tiene evaluaciones enviadas: ya ocurrió y no se puede cancelar.']);

    expect($this->interview->refresh()->cancelled_at)->toBeNull();
    Notification::assertSentOnDemandTimes(InterviewCancelled::class, 0);
});

it('cancels only an interview of this company, for whoever reviews candidates', function (): void {
    $this->actingAs(memberOf($this->a, TenantRole::Viewer));
    cancelInterview($this)->assertForbidden();
    $this->actingAs($this->owner);
    $b = Tenant::factory()->create();
    workIn($b);
    $theirs = Interview::factory()->create(['tenant_id' => $b->id]);
    workIn($this->a);

    cancelInterview($this, $theirs->id)->assertNotFound();

    expect($this->interview->refresh()->cancelled_at)->toBeNull()
        ->and(Interview::query()->withoutGlobalScopes()->whereKey($theirs->id)->value('cancelled_at'))->toBeNull();
    Notification::assertSentOnDemandTimes(InterviewCancelled::class, 0);
});

it('tells the interviewers even when the candidate is out of the process, and the candidate only while in it', function (): void {
    $this->application->update(['disposition' => Disposition::Rejected, 'disposed_at' => now()]);

    cancelInterview($this)->assertSessionHasNoErrors();

    Notification::assertSentOnDemandTimes(InterviewCancelled::class, 2);
    expect(Notification::sent(new AnonymousNotifiable, InterviewCancelled::class, fn ($mail, $channels, AnonymousNotifiable $to): bool => $to->routes['mail'] === 'oscar@example.com'))->toHaveCount(0);
});

it('sends no invitation still in the queue once the interview was cancelled', function (): void {
    resolve(CancelInterview::class)->handle($this->interview->id, $this->owner->id);

    foreach ([SendInterviewInvitation::CANDIDATE, ...$this->team] as $recipient) {
        app()->call([new SendInterviewInvitation($this->a->id, $this->interview->id, $recipient), 'handle']);
    }

    Notification::assertSentOnDemandTimes(InterviewScheduled::class, 3);
});

it('a cancelled interview leaves the board, the profile, the boss\'s portal and Humi', function (): void {
    $card = fn (): mixed => collect($this->get(route('tenant.recruitment.vacancies.show', [$this->a, $this->vacancy->id, 'stage' => 'interview']))->inertiaProps('lanes'))
        ->flatMap(fn (array $lane): array => $lane['cards'])->firstWhere('id', $this->application->id)['next'] ?? null;
    $portal = fn (): mixed => resolve(HiringPortalPage::class)->application($this->boss->id, $this->application)['candidate']['interview'];
    $standing = fn (): array => [resolve(RecruitmentStanding::class)->current()->interviewsUpcoming, resolve(RecruitmentStanding::class)->current()->scorecardsPending];
    $profile = fn (): TestResponse => $this->actingAs($this->laura)->get(route('tenant.recruitment.candidates.show', [$this->a, $this->candidate->id]));
    expect($card())->toBe(['text' => 'Entrevista el 1 dic, 12:00', 'icon' => 'calendar'])
        ->and($portal())->not->toBeNull()
        ->and(resolve(HiringScope::class)->unscored($this->boss->id)->count())->toBe(1)
        ->and($standing())->toBe([1, 0]);
    $profile()->assertInertia(fn (Assert $page) => $page->has('interviews', 1)->where('evaluation.interviewId', $this->interview->id));

    $this->actingAs($this->owner);
    cancelInterview($this)->assertSessionHasNoErrors();

    expect($card())->not->toBe(['text' => 'Entrevista el 1 dic, 12:00', 'icon' => 'calendar'])
        ->and($portal())->toBeNull()
        ->and(resolve(HiringScope::class)->unscored($this->boss->id)->count())->toBe(0)
        ->and($standing())->toBe([0, 0]);
    $profile()->assertInertia(fn (Assert $page) => $page->where('interviews', [])->where('evaluation', null));
    // Once its day went by, nobody owes it a scorecard either.
    $this->travelTo('2026-12-02 18:00:00');
    expect($standing())->toBe([0, 0]);
});

it('does not move an interview cancelled after it was loaded to be rescheduled', function (): void {
    $loaded = Interview::query()->findOrFail($this->interview->id);
    Interview::query()->whereKey($loaded->id)->update(['cancelled_at' => now()]);

    expect(fn () => resolve(RescheduleInterview::class)->handle($loaded, new InterviewSlot(
        CarbonImmutable::parse('2026-12-02 15:00:00'), CarbonImmutable::parse('2026-12-02 16:00:00'), 'Planta', null), $this->owner->id))
        ->toThrow(ValidationException::class, 'Esta entrevista se canceló: agenda una nueva.');

    expect($this->interview->refresh()->starts_at->equalTo(CarbonImmutable::parse('2026-12-01 18:00:00')))->toBeTrue()
        ->and($this->interview->sequence)->toBe(0);
    Notification::assertSentOnDemandTimes(InterviewScheduled::class, 3);
});

it('does not cancel an interview whose scorecard arrives while it is being cancelled', function (): void {
    // The scorecard lands just before the cancellation writes: it must still see it.
    $landed = false;
    Event::listen(TransactionBeginning::class, function () use (&$landed): void {
        if (! $landed) {
            $landed = true;
            Scorecard::factory()->create(['tenant_id' => $this->a->id, 'interview_id' => $this->interview->id, 'interviewer_key' => $this->team[0], 'submitted_at' => now()]);
        }
    });

    expect(fn () => resolve(CancelInterview::class)->handle($this->interview->id, $this->owner->id))
        ->toThrow(ValidationException::class, 'Esta entrevista ya tiene evaluaciones enviadas: ya ocurrió y no se puede cancelar.');

    expect($this->interview->refresh()->cancelled_at)->toBeNull();
    Notification::assertSentOnDemandTimes(InterviewCancelled::class, 0);
});

it('takes no scorecard of an interview cancelled after it was loaded', function (): void {
    $loaded = Interview::query()->findOrFail($this->interview->id);
    resolve(CancelInterview::class)->handle($this->interview->id, $this->owner->id);

    expect(fn () => resolve(SubmitScorecard::class)->handle($loaded, $this->team[0], new ScorecardData([], Recommendation::Yes, null)))
        ->toThrow(ValidationException::class, 'Esta entrevista se canceló.');

    expect(Scorecard::query()->count())->toBe(0);
});

it('locks the interview before it looks for scorecards, and only then cancels it', function (): void {
    DB::enableQueryLog();

    resolve(CancelInterview::class)->handle($this->interview->id, $this->owner->id);

    $queries = collect(DB::getQueryLog())->pluck('query')->values();
    $lock = $queries->search(fn (string $query): bool => str_starts_with($query, 'select') && str_contains($query, 'from "interviews"') && str_contains($query, 'for update'));
    $check = $queries->search(fn (string $query): bool => str_contains($query, 'from "scorecards"'));
    $update = $queries->search(fn (string $query): bool => str_starts_with($query, 'update "interviews"'));
    expect($lock)->toBeInt()->and($check)->toBeGreaterThan($lock)->and($update)->toBeGreaterThan($check)
        ->and($queries[$update])->not->toContain('scorecards');
});

it('gives the invitation, the new time and the cancellation the same organizer, whoever did each: the company\'s sender', function (): void {
    config(['mail.from.address' => 'avisos@humetria.mx', 'mail.from.name' => 'Humetría']);
    $organizer = fn (string $ics): array => array_values(array_filter(explode("\r\n", str_replace("\r\n ", '', $ics)), fn (string $line): bool => str_starts_with($line, 'ORGANIZER')));
    // Scheduled by the owner in beforeEach (with the old config), so it is sent again now; moved and cancelled by Laura.
    Notification::fake();
    $this->actingAs($this->laura);
    resolve(RescheduleInterview::class)->handle($this->interview, new InterviewSlot(
        CarbonImmutable::parse('2026-12-02 15:00:00'), CarbonImmutable::parse('2026-12-02 16:00:00'), 'Planta', null), $this->laura->id);
    resolve(CancelInterview::class)->handle($this->interview->id, $this->laura->id);

    $moved = Notification::sent(new AnonymousNotifiable, InterviewScheduled::class, fn ($mail, $channels, AnonymousNotifiable $to): bool => $to->routes['mail'] === 'oscar@example.com')->sole();
    expect($organizer($moved->ics))->toBe(['ORGANIZER;CN="Humetría":mailto:avisos@humetria.mx'])
        ->and($organizer(cancellationTo('oscar@example.com')->ics))->toBe(['ORGANIZER;CN="Humetría":mailto:avisos@humetria.mx'])
        ->and($organizer(cancellationTo('jesus@acme.mx')->ics))->toBe(['ORGANIZER;CN="Humetría":mailto:avisos@humetria.mx']);
});
