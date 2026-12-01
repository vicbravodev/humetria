<?php

declare(strict_types=1);

use App\Models\AuditEntry;
use App\Modules\Billing\Contracts\StorageGuard;
use App\Modules\Billing\Exceptions\StorageQuotaExceeded;
use App\Modules\Organization\Models\Employee;
use App\Modules\Recruitment\Actions\AddCandidateManually;
use App\Modules\Recruitment\Actions\EnsureRecruitmentDefaults;
use App\Modules\Recruitment\Actions\MoveApplication;
use App\Modules\Recruitment\Actions\RejectApplications;
use App\Modules\Recruitment\Enums\Disposition;
use App\Modules\Recruitment\Enums\StageType;
use App\Modules\Recruitment\Enums\SystemSource;
use App\Modules\Recruitment\Enums\TransitionEvent;
use App\Modules\Recruitment\Jobs\ExtractFileText;
use App\Modules\Recruitment\Jobs\SendPrivacyNotice;
use App\Modules\Recruitment\Jobs\SendRejection;
use App\Modules\Recruitment\Jobs\SendStageChanged;
use App\Modules\Recruitment\Models\AiAssessment;
use App\Modules\Recruitment\Models\Application;
use App\Modules\Recruitment\Models\Candidate;
use App\Modules\Recruitment\Models\CandidateFile;
use App\Modules\Recruitment\Models\Interview;
use App\Modules\Recruitment\Models\InterviewInterviewer;
use App\Modules\Recruitment\Models\PipelineStage;
use App\Modules\Recruitment\Models\RecruitmentSetting;
use App\Modules\Recruitment\Models\RejectionReason;
use App\Modules\Recruitment\Models\Scorecard;
use App\Modules\Recruitment\Models\Source;
use App\Modules\Recruitment\Models\StageTransition;
use App\Modules\Recruitment\Models\Vacancy;
use App\Modules\Recruitment\Models\VacancyQuestion;
use App\Modules\Recruitment\Notifications\AddedToProcess;
use App\Modules\Recruitment\Notifications\ApplicationRejected;
use App\Modules\Recruitment\Notifications\StageChanged;
use App\Modules\Recruitment\Support\PipelineBoard;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

mutates(MoveApplication::class, RejectApplications::class, AddCandidateManually::class, PipelineBoard::class, SendPrivacyNotice::class, SendRejection::class, SendStageChanged::class, App\Modules\Recruitment\Support\CandidateEmail::class, ExtractFileText::class);

// The process of a vacancy in the panel: a lane per stage, applications moved only by a person (never to an offer or a hire
// from here), rejected in bulk with a reason and a delayed email, and candidates added by hand with their source.

beforeEach(function (): void {
    $this->travelTo('2026-11-27 18:00:00');
    Notification::fake();
    Storage::fake(config()->string('filesystems.recruitment_files'));
    $this->a = Tenant::factory()->create(['slug' => 'acme', 'trade_name' => 'Aceros del Norte']);
    $this->actingAs($this->owner = memberOf($this->a, TenantRole::Owner));
    workIn($this->a);
    resolve(EnsureRecruitmentDefaults::class)->handle();
    $this->vacancy = pipelineVacancy($this->a);
});

/** An open vacancy with the six stages of the «Estándar» pipeline; «Filtro» tells the candidate. */
function pipelineVacancy(Tenant $tenant, string $title = 'Técnico de mantenimiento eléctrico'): Vacancy
{
    $vacancy = Vacancy::factory()->open()->create(['tenant_id' => $tenant->id, 'title' => $title]);
    $stages = [['Postulados', StageType::Applied], ['Filtro', StageType::Screening], ['Entrevista', StageType::Interview], ['Evaluación', StageType::Assessment], ['Oferta', StageType::Offer], ['Contratados', StageType::Hired]];

    foreach ($stages as $position => [$name, $type]) {
        PipelineStage::factory()->create(['tenant_id' => $tenant->id, 'vacancy_id' => $vacancy->id, 'pipeline_template_id' => null, 'name' => $name, 'type' => $type, 'position' => $position, 'notify_candidate' => $type === StageType::Screening]);
    }

    return $vacancy;
}

function laneOf(Vacancy $vacancy, StageType $type): PipelineStage
{
    return PipelineStage::query()->withoutGlobalScopes()->where('vacancy_id', $vacancy->id)->where('type', $type)->firstOrFail();
}

/** An application of the vacancy by a candidate of that name, in that stage. */
function applicant(Vacancy $vacancy, string $name, StageType $type = StageType::Applied, array $overrides = []): Application
{
    $candidate = Candidate::factory()->create(['tenant_id' => $vacancy->tenant_id, 'name' => $name, 'email' => str($name)->slug().'@example.com']);

    return Application::factory()->create(['tenant_id' => $vacancy->tenant_id, 'candidate_id' => $candidate->id, 'vacancy_id' => $vacancy->id, 'pipeline_stage_id' => laneOf($vacancy, $type)->id, ...$overrides]);
}

function board(object $test, array $query = []): Illuminate\Testing\TestResponse
{
    return $test->get(route('tenant.recruitment.vacancies.show', [$test->a, $test->vacancy->id, ...$query]));
}

function moveOnBoard(object $test, array $applications, PipelineStage $stage): Illuminate\Testing\TestResponse
{
    return $test->post(route('tenant.recruitment.applications.move', [$test->a, $test->vacancy->id]), [
        'application_ids' => array_map(fn (Application $application): string => $application->id, $applications), 'stage_id' => $stage->id,
    ]);
}

function rejectAll(object $test, array $applications, ?string $reasonId = null): Illuminate\Testing\TestResponse
{
    return $test->post(route('tenant.recruitment.applications.reject', [$test->a, $test->vacancy->id]), [
        'application_ids' => array_map(fn (Application $application): string => $application->id, $applications),
        'reason_id' => $reasonId ?? RejectionReason::query()->whereNull('archived_at')->orderBy('position')->firstOrFail()->id,
    ]);
}

it('moving writes a transition with who and when', function (): void {
    $application = applicant($this->vacancy, 'Rogelio Cantú');

    moveOnBoard($this, [$application], laneOf($this->vacancy, StageType::Interview))->assertSessionHasNoErrors()->assertRedirect();

    expect($application->refresh()->pipeline_stage_id)->toBe(laneOf($this->vacancy, StageType::Interview)->id);
    $transition = StageTransition::query()->where('application_id', $application->id)->sole();
    expect($transition->only(['vacancy_id', 'source_id', 'actor_key']))->toBe(['vacancy_id' => $this->vacancy->id, 'source_id' => $application->source_id, 'actor_key' => "user:{$this->owner->id}"])
        ->and($transition->from_type)->toBe(StageType::Applied)
        ->and($transition->to_type)->toBe(StageType::Interview)
        ->and($transition->event)->toBe(TransitionEvent::Moved)
        ->and($transition->from_stage_id)->toBe(laneOf($this->vacancy, StageType::Applied)->id)
        ->and($transition->to_stage_id)->toBe(laneOf($this->vacancy, StageType::Interview)->id)
        ->and($transition->occurred_at->toIso8601String())->toBe(CarbonImmutable::now()->toIso8601String());
});

it('moving an active application to the stage it is in changes nothing and writes nothing', function (): void {
    Queue::fake();
    $application = applicant($this->vacancy, 'Rogelio Cantú', StageType::Screening);

    resolve(MoveApplication::class)->handle($application, laneOf($this->vacancy, StageType::Screening), $this->owner->id);

    expect(StageTransition::query()->where('application_id', $application->id)->exists())->toBeFalse()
        ->and($application->refresh()->pipeline_stage_id)->toBe(laneOf($this->vacancy, StageType::Screening)->id);
    Queue::assertNothingPushed();
});

it('tells the candidate when the stage says so, with their personal link, and stays quiet otherwise', function (): void {
    $first = applicant($this->vacancy, 'Rogelio Cantú');
    $second = applicant($this->vacancy, 'Itzel Garza');

    moveOnBoard($this, [$first], laneOf($this->vacancy, StageType::Screening))->assertSessionHasNoErrors();
    moveOnBoard($this, [$second], laneOf($this->vacancy, StageType::Interview))->assertSessionHasNoErrors();

    Notification::assertSentOnDemandTimes(StageChanged::class, 1);
    Notification::assertSentOnDemand(StageChanged::class, function (StageChanged $mail, array $channels, AnonymousNotifiable $to): bool {
        $message = $mail->toMail($to);

        return $to->routes['mail'] === 'rogelio-cantu@example.com'
            && $message->subject === 'Su postulación a Técnico de mantenimiento eléctrico avanzó'
            && $message->greeting === 'Hola, Rogelio Cantú'
            && str_starts_with((string) $message->actionUrl, route('careers.status.show', 'acme').'/');
    });
});

it('cannot move to hired here, nor to the offer', function (StageType $type): void {
    $application = applicant($this->vacancy, 'Rogelio Cantú');

    moveOnBoard($this, [$application], laneOf($this->vacancy, $type))->assertSessionHasErrors('stage_id');

    expect($application->refresh()->pipeline_stage_id)->toBe(laneOf($this->vacancy, StageType::Applied)->id)
        ->and(StageTransition::query()->where('application_id', $application->id)->exists())->toBeFalse();
})->with([StageType::Hired, StageType::Offer]);

it('refuses a stage of another vacancy and an application of another vacancy', function (): void {
    $other = pipelineVacancy($this->a, 'Operador de montacargas');
    $mine = applicant($this->vacancy, 'Rogelio Cantú');
    $theirs = applicant($other, 'Itzel Garza');

    moveOnBoard($this, [$mine], laneOf($other, StageType::Screening))->assertSessionHasErrors('stage_id');
    moveOnBoard($this, [$theirs], laneOf($this->vacancy, StageType::Screening))->assertSessionHasErrors('application_ids');

    expect($theirs->refresh()->pipeline_stage_id)->toBe(laneOf($other, StageType::Applied)->id);
});

it('moving a rejected application returns it to the process; a withdrawn one stays where the candidate left it', function (): void {
    $rejected = applicant($this->vacancy, 'Rogelio Cantú');
    $withdrawn = applicant($this->vacancy, 'Itzel Garza', overrides: ['disposition' => Disposition::Withdrawn, 'disposed_at' => now()]);
    rejectAll($this, [$rejected])->assertSessionHasNoErrors();

    moveOnBoard($this, [$rejected], laneOf($this->vacancy, StageType::Interview))->assertSessionHasNoErrors();
    moveOnBoard($this, [$withdrawn], laneOf($this->vacancy, StageType::Interview))->assertSessionHasErrors('application_ids');

    expect($rejected->refresh()->disposition)->toBe(Disposition::Active)
        ->and($rejected->rejection_reason_id)->toBeNull()
        ->and($rejected->disposed_at)->toBeNull()
        ->and($withdrawn->refresh()->disposition)->toBe(Disposition::Withdrawn)
        ->and($withdrawn->pipeline_stage_id)->toBe(laneOf($this->vacancy, StageType::Applied)->id);
});

it('bulk reject sets reason, date and who, and queues delayed emails', function (): void {
    Queue::fake();
    RecruitmentSetting::query()->update(['rejection_delay_hours' => 24]);
    $reason = RejectionReason::query()->whereNull('archived_at')->orderBy('position')->firstOrFail();
    $first = applicant($this->vacancy, 'Rogelio Cantú');
    $second = applicant($this->vacancy, 'Itzel Garza', StageType::Interview);
    $withdrawn = applicant($this->vacancy, 'Fernando Leal', overrides: ['disposition' => Disposition::Withdrawn, 'disposed_at' => now()->subDay()]);

    rejectAll($this, [$first, $second, $withdrawn], $reason->id)->assertSessionHasNoErrors()->assertSessionHas('inertia.flash_data.toast.message', '2 postulaciones rechazadas.');

    foreach ([$first, $second] as $application) {
        $application->refresh();
        expect($application->disposition)->toBe(Disposition::Rejected)
            ->and($application->rejection_reason_id)->toBe($reason->id)
            ->and($application->disposed_by_user_id)->toBe($this->owner->id)
            ->and($application->disposed_at?->toIso8601String())->toBe(CarbonImmutable::now()->toIso8601String());
    }

    expect($withdrawn->refresh()->disposition)->toBe(Disposition::Withdrawn)
        ->and(StageTransition::query()->whereIn('application_id', [$first->id, $second->id])->where('actor_key', "user:{$this->owner->id}")->count())->toBe(2);
    Queue::assertPushed(SendRejection::class, 2);
    Queue::assertPushed(SendRejection::class, fn (SendRejection $job): bool => $job->applicationId === $first->id && $job->delay instanceof DateTimeInterface
        && CarbonImmutable::instance($job->delay)->equalTo(CarbonImmutable::now()->addHours(24)));
});

it('refuses an archived reason and one of another company', function (): void {
    $application = applicant($this->vacancy, 'Rogelio Cantú');
    $archived = RejectionReason::query()->firstOrFail();
    $archived->update(['archived_at' => now()]);
    $b = Tenant::factory()->create();
    $theirs = RejectionReason::factory()->create(['tenant_id' => $b->id]);

    rejectAll($this, [$application], $archived->id)->assertSessionHasErrors('reason_id');
    rejectAll($this, [$application], $theirs->id)->assertSessionHasErrors('reason_id');

    expect($application->refresh()->disposition)->toBe(Disposition::Active);
});

it('un-rejecting before the delay cancels the email', function (): void {
    Queue::fake();
    $application = applicant($this->vacancy, 'Rogelio Cantú');
    rejectAll($this, [$application]);
    $first = Queue::pushed(SendRejection::class)->sole();

    moveOnBoard($this, [$application], laneOf($this->vacancy, StageType::Applied));
    app()->call([$first, 'handle']);
    Notification::assertNothingSent();

    // Rejected again, the first email still waits for a rejection that is no longer the one it was for.
    $this->travel(1)->minute();
    rejectAll($this, [$application]);
    $second = Queue::pushed(SendRejection::class)->last();
    app()->call([$first, 'handle']);
    Notification::assertNothingSent();
    app()->call([$second, 'handle']);
    Notification::assertSentOnDemandTimes(ApplicationRejected::class, 1);
});

it('the rejection email goes in the company\'s words, as «usted», with the personal link', function (): void {
    RecruitmentSetting::query()->update(['rejection_delay_hours' => 0]);
    $application = applicant($this->vacancy, 'Rogelio Cantú');

    rejectAll($this, [$application]);

    Notification::assertSentOnDemand(ApplicationRejected::class, function (ApplicationRejected $mail, array $channels, AnonymousNotifiable $to): bool {
        $message = $mail->toMail($to);

        return $to->routes['mail'] === 'rogelio-cantu@example.com'
            && $message->subject === 'Sobre su postulación a Técnico de mantenimiento eléctrico'
            && in_array('Gracias por su interés en Técnico de mantenimiento eléctrico en Aceros del Norte y por el tiempo que nos dedicó. En esta ocasión decidimos continuar con otras personas.', $message->introLines, true)
            && str_starts_with((string) $message->actionUrl, route('careers.status.show', 'acme').'/');
    });
});

it('withdrawn candidates get nothing', function (): void {
    $application = applicant($this->vacancy, 'Rogelio Cantú', overrides: ['disposition' => Disposition::Withdrawn, 'disposed_at' => now()]);

    SendStageChanged::dispatch($this->a->id, $application->id);
    $this->post(route('tenant.recruitment.vacancies.close', [$this->a, $this->vacancy->id]), ['reason' => 'Se cubrió con personal interno'])->assertSessionHasNoErrors();

    Notification::assertNothingSent();
});

// I1 (final review): closing a vacancy ends what was still in its process with a step of its own, «vacancy closed», and no
// email (RH rejects in bulk, with the email, before closing when it wants them told). The retention clock of those
// candidates starts then (RetentionTest).
it('closing a vacancy ends each active application with a «vacancy closed» step and writes to nobody', function (): void {
    $applied = applicant($this->vacancy, 'Rogelio Cantú');
    $interview = applicant($this->vacancy, 'Itzel Garza', StageType::Interview);
    $rejected = applicant($this->vacancy, 'Fernando Leal', overrides: ['disposition' => Disposition::Rejected, 'disposed_at' => now()->subDay()]);

    $this->post(route('tenant.recruitment.vacancies.close', [$this->a, $this->vacancy->id]), ['reason' => 'Se canceló el puesto'])->assertSessionHasNoErrors();

    foreach ([[$applied, StageType::Applied], [$interview, StageType::Interview]] as [$application, $type]) {
        $application->refresh();
        $step = StageTransition::query()->where('application_id', $application->id)->where('event', TransitionEvent::Closed)->sole();
        expect($application->disposition)->toBe(Disposition::Closed)
            ->and($application->disposed_at?->toIso8601String())->toBe(now()->toIso8601String())
            ->and($application->disposed_by_user_id)->toBe($this->owner->id)
            ->and($application->pipeline_stage_id)->toBe(laneOf($this->vacancy, $type)->id)
            ->and($step->only(['from_type', 'to_type', 'from_stage_id', 'to_stage_id', 'actor_key']))
            ->toBe(['from_type' => $type, 'to_type' => $type, 'from_stage_id' => $application->pipeline_stage_id, 'to_stage_id' => $application->pipeline_stage_id, 'actor_key' => "user:{$this->owner->id}"]);
    }

    expect($rejected->refresh()->disposition)->toBe(Disposition::Rejected)
        ->and(StageTransition::query()->where('application_id', $rejected->id)->exists())->toBeFalse();
    Notification::assertNothingSent();
});

it('an application ended by the close shows in the rejected view as «Vacante cerrada», and cannot be brought back', function (): void {
    $application = applicant($this->vacancy, 'Rogelio Cantú');
    $this->post(route('tenant.recruitment.vacancies.close', [$this->a, $this->vacancy->id]), ['reason' => 'Se canceló el puesto']);

    board($this, ['view' => 'rejected'])->assertInertia(fn (Assert $page) => $page
        ->where('counts.rejected', 1)->where('counts.active', 0)
        ->where('lanes.0.cards.0.next', ['text' => 'Vacante cerrada', 'icon' => 'rejected']));
    moveOnBoard($this, [$application], laneOf($this->vacancy, StageType::Screening))->assertSessionHasErrors();
    expect($application->refresh()->disposition)->toBe(Disposition::Closed);
});

it('shows each stage as a lane with its count and five cards, and «Ver N más» brings five more of that lane', function (): void {
    foreach (range(1, 7) as $n) {
        $this->travel(1)->minute();
        applicant($this->vacancy, "Candidato {$n}");
    }

    applicant($this->vacancy, 'Daniel Rocha', StageType::Interview);
    $applied = laneOf($this->vacancy, StageType::Applied);

    board($this)->assertOk()->assertInertia(fn (Assert $page) => $page->component('recruitment/vacancy')
        ->where('vacancy.title', 'Técnico de mantenimiento eléctrico')
        ->has('lanes', 6)
        ->where('lanes.0.name', 'Postulados')
        ->where('lanes.0.count', 7)
        ->has('lanes.0.cards', PipelineBoard::PER_LANE)
        ->where('lanes.0.cards.0.name', 'Candidato 1')
        ->where('lanes.0.more', 2)
        ->where('lanes.2.count', 1)
        ->where('lanes.2.cards.0.name', 'Daniel Rocha')
        ->where('lanes.2.more', 0));

    board($this, ['stage' => $applied->id, 'page' => 2])->assertInertia(fn (Assert $page) => $page
        ->where('stage', $applied->id)
        ->has('lanes.0.cards', 7)
        ->where('lanes.0.more', 0)
        ->has('lanes.2.cards', 1));
});

it('a stage type in the address stands for the first stage of that type, as the vacancies list links it', function (): void {
    board($this, ['stage' => 'interview'])->assertInertia(fn (Assert $page) => $page->where('stage', laneOf($this->vacancy, StageType::Interview)->id));
    board($this, ['stage' => 'nonsense'])->assertInertia(fn (Assert $page) => $page->where('stage', laneOf($this->vacancy, StageType::Applied)->id));
});

it('counts the views: in process (the hired too), rejected and withdrawn', function (): void {
    applicant($this->vacancy, 'Rogelio Cantú');
    applicant($this->vacancy, 'Gerardo Treviño', StageType::Hired, ['disposition' => Disposition::Hired, 'disposed_at' => now()]);
    applicant($this->vacancy, 'Itzel Garza', overrides: ['disposition' => Disposition::Rejected, 'disposed_at' => now()]);
    applicant($this->vacancy, 'Fernando Leal', overrides: ['disposition' => Disposition::Withdrawn, 'disposed_at' => now()]);

    board($this)->assertInertia(fn (Assert $page) => $page->where('view', 'active')
        ->where('counts', ['active' => 2, 'rejected' => 1, 'withdrawn' => 1])
        ->where('lanes.0.count', 1)
        ->where('lanes.5.cards.0.name', 'Gerardo Treviño'));
    board($this, ['view' => 'rejected'])->assertInertia(fn (Assert $page) => $page->where('view', 'rejected')
        ->where('lanes.0.cards.0.name', 'Itzel Garza')
        ->where('lanes.0.count', 1));
    board($this, ['view' => 'withdrawn'])->assertInertia(fn (Assert $page) => $page->where('lanes.0.cards.0.name', 'Fernando Leal'));
});

it('knockout filter lists only flagged', function (): void {
    VacancyQuestion::factory()->create(['tenant_id' => $this->a->id, 'vacancy_id' => $this->vacancy->id, 'text' => '¿Cuenta con constancia DC-3 de trabajos eléctricos?', 'knockout' => true]);
    applicant($this->vacancy, 'Rogelio Cantú');
    applicant($this->vacancy, 'Itzel Garza', overrides: ['knockout_failed_at' => now()]);
    applicant($this->vacancy, 'Hugo Benavides', overrides: ['knockout_failed_at' => now(), 'disposition' => Disposition::Rejected, 'disposed_at' => now()]);

    board($this)->assertInertia(fn (Assert $page) => $page->where('knockout', ['count' => 1, 'only' => false, 'questions' => ['¿Cuenta con constancia DC-3 de trabajos eléctricos?']])
        ->where('lanes.0.count', 2)
        ->where('lanes.0.cards.1.knockout', true)
        ->where('lanes.0.cards.0.knockout', false));
    board($this, ['knockout' => '1'])->assertInertia(fn (Assert $page) => $page->where('knockout.only', true)
        ->where('lanes.0.count', 1)
        ->has('lanes.0.cards', 1)
        ->where('lanes.0.cards.0.name', 'Itzel Garza'));
});

it('searches by the candidate\'s name', function (): void {
    applicant($this->vacancy, 'Rogelio Cantú');
    applicant($this->vacancy, 'Itzel Garza');

    board($this, ['q' => 'itzel'])->assertInertia(fn (Assert $page) => $page->where('filters.q', 'itzel')->where('lanes.0.count', 1)->where('lanes.0.cards.0.name', 'Itzel Garza'));
});

it('leaves out a blocked candidate', function (): void {
    $application = applicant($this->vacancy, 'Rogelio Cantú');
    Candidate::query()->whereKey($application->candidate_id)->update(['blocked_at' => now()]);

    board($this)->assertInertia(fn (Assert $page) => $page->where('lanes.0.count', 0)->where('counts.active', 0));
});

it('each card says its source, its next step, its bars and how long it has waited, late from five days', function (): void {
    $source = Source::query()->firstOrFail();
    $late = applicant($this->vacancy, 'Mariela Solís', overrides: ['source_id' => $source->id, 'applied_at' => now()->subDays(PipelineBoard::LATE_AFTER_DAYS)]);
    AiAssessment::factory()->create(['tenant_id' => $this->a->id, 'application_id' => $late->id, 'met_count' => 3, 'criteria_count' => 5, 'created_at' => now()->subDay()]);
    AiAssessment::factory()->create(['tenant_id' => $this->a->id, 'application_id' => $late->id, 'met_count' => 4, 'criteria_count' => 5]);
    $fresh = applicant($this->vacancy, 'Rogelio Cantú', overrides: ['applied_at' => now()->subDays(PipelineBoard::LATE_AFTER_DAYS - 1)]);
    $interviewed = applicant($this->vacancy, 'Daniel Rocha', StageType::Interview);
    StageTransition::factory()->create(['tenant_id' => $this->a->id, 'vacancy_id' => $this->vacancy->id, 'application_id' => $interviewed->id, 'source_id' => $interviewed->source_id, 'to_type' => StageType::Interview, 'occurred_at' => now()->subDays(2)]);
    $interview = Interview::factory()->create(['tenant_id' => $this->a->id, 'application_id' => $interviewed->id, 'starts_at' => now()->addDay(), 'ends_at' => now()->addDay()->addHour()]);
    InterviewInterviewer::factory()->count(2)->create(['tenant_id' => $this->a->id, 'interview_id' => $interview->id]);
    Scorecard::factory()->create(['tenant_id' => $this->a->id, 'interview_id' => $interview->id]);

    board($this)->assertInertia(fn (Assert $page) => $page
        ->where('lanes.0.cards.0', ['id' => $late->id, 'candidateId' => $late->candidate_id, 'name' => 'Mariela Solís', 'source' => $source->name, 'stageId' => laneOf($this->vacancy, StageType::Applied)->id,
            'next' => ['text' => 'Por revisar', 'icon' => 'alert'], 'score' => ['label' => 'IA · requisitos', 'met' => 4, 'of' => 5], 'knockout' => false, 'days' => 5, 'late' => true])
        ->where('lanes.0.cards.1.id', $fresh->id)
        ->where('lanes.0.cards.1.late', false)
        ->where('lanes.0.cards.1.score', null)
        ->where('lanes.0.cards.1.next', ['text' => 'Por revisar', 'icon' => 'review'])
        ->where('lanes.2.cards.0.days', 2)
        ->where('lanes.2.cards.0.next', ['text' => 'Entrevista el 28 nov, 12:00', 'icon' => 'calendar'])
        ->where('lanes.2.cards.0.score', ['label' => 'Evaluaciones', 'met' => 1, 'of' => 2]));
});

it('the board loads in a fixed number of queries for 5 and for 50 applications', function (): void {
    $fill = function (int $count): void {
        foreach (range(1, $count) as $n) {
            $application = applicant($this->vacancy, "Persona {$n} ".str()->random(6), [StageType::Applied, StageType::Screening, StageType::Interview][$n % 3]);
            AiAssessment::factory()->create(['tenant_id' => $this->a->id, 'application_id' => $application->id, 'met_count' => 2, 'criteria_count' => 4]);
            Interview::factory()->create(['tenant_id' => $this->a->id, 'application_id' => $application->id]);
        }
    };
    $fill(5);
    board($this)->assertOk();
    DB::enableQueryLog();
    board($this)->assertOk();
    $forFive = count(DB::getQueryLog());
    DB::disableQueryLog();

    $fill(45);

    $this->expectsDatabaseQueryCount($forFive);
    board($this)->assertOk()->assertInertia(fn (Assert $page) => $page->where('counts.active', 50));
});

it('props carry no CV text and no answers', function (): void {
    $application = applicant($this->vacancy, 'Rogelio Cantú', overrides: ['answers' => ['q1' => 'Respuesta muy privada']]);
    CandidateFile::factory()->create(['tenant_id' => $this->a->id, 'candidate_id' => $application->candidate_id, 'application_id' => $application->id, 'kind' => 'cv', 'extracted_text' => 'Texto del CV muy privado', 'text_status' => 'ok']);

    $props = json_encode(board($this)->assertOk()->inertiaProps());

    expect($props)->not->toContain('Respuesta muy privada')
        ->not->toContain('Texto del CV muy privado')
        ->not->toContain('rogelio-cantu@example.com')
        ->and(array_keys(board($this)->inertiaProps('lanes.0.cards.0')))->toBe(['id', 'candidateId', 'name', 'source', 'stageId', 'next', 'score', 'knockout', 'days', 'late']);
});

it('audit on reject', function (): void {
    $application = applicant($this->vacancy, 'Rogelio Cantú');
    $reason = RejectionReason::query()->whereNull('archived_at')->firstOrFail();

    rejectAll($this, [$application], $reason->id);

    $entry = AuditEntry::query()->where('event', 'recruitment.applications_rejected')->sole();
    expect($entry->subject_id)->toBe($this->vacancy->id)
        ->and($entry->metadata)->toBe(['count' => 1, 'reason_id' => $reason->id]);
});

it('a viewer sees only how many are in each stage: no names, no sources, and a search that counts nothing', function (): void {
    $application = applicant($this->vacancy, 'Rogelio Cantú');
    applicant($this->vacancy, 'Itzel Garza', StageType::Interview);
    $this->actingAs(memberOf($this->a, TenantRole::Viewer));

    $props = json_encode(board($this)->assertOk()->assertInertia(fn (Assert $page) => $page->where('canReview', false)->where('reasons', [])->where('sources', [])
        ->where('lanes.0.count', 1)->where('lanes.0.cards', [])->where('lanes.0.more', 0)
        ->where('lanes.2.count', 1)->where('lanes.2.cards', [])
        ->where('counts.active', 2))->inertiaProps());
    expect($props)->not->toContain('Rogelio')->not->toContain('Itzel')->not->toContain('Página de empleos');

    // A typed name narrows nothing: the counts never tell whether that person applied.
    board($this, ['q' => 'itzel'])->assertInertia(fn (Assert $page) => $page->where('filters.q', '')->where('counts.active', 2)->where('lanes.0.count', 1));

    moveOnBoard($this, [$application], laneOf($this->vacancy, StageType::Screening))->assertForbidden();
    rejectAll($this, [$application])->assertForbidden();
    $this->post(route('tenant.recruitment.applications.store', [$this->a, $this->vacancy->id]), [])->assertForbidden();
});

it('whoever reviews candidates sees them, and searches them', function (): void {
    applicant($this->vacancy, 'Rogelio Cantú');
    applicant($this->vacancy, 'Itzel Garza');
    $this->actingAs(memberOf($this->a, TenantRole::Recruiter));

    board($this, ['q' => 'itzel'])->assertOk()->assertInertia(fn (Assert $page) => $page->where('canReview', true)->where('filters.q', 'itzel')
        ->where('lanes.0.count', 1)->where('lanes.0.cards.0.name', 'Itzel Garza'));
});

it('B gets 404 on A\'s board and its applications', function (): void {
    $application = applicant($this->vacancy, 'Rogelio Cantú');
    $b = Tenant::factory()->create(['slug' => 'bravo']);
    $this->actingAs(memberOf($b, TenantRole::Owner));
    workIn($b);
    resolve(EnsureRecruitmentDefaults::class)->handle();
    $theirs = pipelineVacancy($b);

    $this->get(route('tenant.recruitment.vacancies.show', [$b, $this->vacancy->id]))->assertNotFound();
    $this->post(route('tenant.recruitment.applications.move', [$b, $theirs->id]), ['application_ids' => [$application->id], 'stage_id' => laneOf($theirs, StageType::Screening)->id])->assertSessionHasErrors('application_ids');
    $this->post(route('tenant.recruitment.applications.move', [$b, $this->vacancy->id]), ['application_ids' => [$application->id], 'stage_id' => laneOf($theirs, StageType::Screening)->id])->assertNotFound();

    workIn($this->a);
    expect($application->refresh()->pipeline_stage_id)->toBe(laneOf($this->vacancy, StageType::Applied)->id);
});

it('adds a candidate by hand with their source, in the first stage, reading the CV in the queue', function (): void {
    Queue::fake();
    $source = Source::query()->whereNull('system_key')->firstOrFail();

    $this->post(route('tenant.recruitment.applications.store', [$this->a, $this->vacancy->id]), [
        'name' => 'Brenda Castillo', 'email' => 'Brenda@Example.com', 'mobile' => '8112345678', 'source_id' => $source->id,
        'cv' => UploadedFile::fake()->createWithContent('cv.pdf', '%PDF-1.4 cv'),
    ])->assertSessionHasNoErrors()->assertSessionHas('inertia.flash_data.toast.message', 'Brenda Castillo está en Postulados.');

    $application = Application::query()->sole();
    expect($application->only(['vacancy_id', 'source_id', 'pipeline_stage_id', 'employee_id']))->toBe(['vacancy_id' => $this->vacancy->id, 'source_id' => $source->id, 'pipeline_stage_id' => laneOf($this->vacancy, StageType::Applied)->id, 'employee_id' => null])
        ->and(Candidate::query()->sole()->email)->toBe('brenda@example.com')
        ->and(StageTransition::query()->where('application_id', $application->id)->sole()->only(['event', 'actor_key', 'from_stage_id', 'to_stage_id']))
        ->toBe(['event' => TransitionEvent::Applied, 'actor_key' => "user:{$this->owner->id}", 'from_stage_id' => null, 'to_stage_id' => laneOf($this->vacancy, StageType::Applied)->id]);
    $file = CandidateFile::query()->sole();
    expect($file->kind)->toBe('cv')->and($file->application_id)->toBe($application->id);
    Storage::disk(config()->string('filesystems.recruitment_files'))->assertExists($file->path);
    Queue::assertPushed(ExtractFileText::class, fn (ExtractFileText $job): bool => $job->fileId === $file->id);
});

it('the source is mandatory, the CV is optional and a person already in the process is a field error', function (): void {
    $add = fn (array $data) => $this->post(route('tenant.recruitment.applications.store', [$this->a, $this->vacancy->id]), ['name' => 'Brenda Castillo', 'email' => 'brenda@example.com', ...$data]);
    $source = Source::query()->whereNull('system_key')->firstOrFail();

    $add([])->assertSessionHasErrors(['source_id' => 'Elige de dónde llegó la persona.']);
    $add(['source_id' => $source->id])->assertSessionHasNoErrors();
    $add(['source_id' => $source->id, 'name' => 'Otro nombre'])->assertSessionHasErrors(['email' => 'Esta persona ya está en el proceso de esta vacante.']);

    expect(Application::query()->count())->toBe(1)->and(CandidateFile::query()->count())->toBe(0);
});

it('drops the CV it stored when the person turns out to be already in the process', function (): void {
    $add = fn (array $data) => $this->post(route('tenant.recruitment.applications.store', [$this->a, $this->vacancy->id]), ['name' => 'Brenda Castillo', 'email' => 'brenda@example.com', 'source_id' => Source::query()->whereNull('system_key')->firstOrFail()->id, ...$data]);
    $add([])->assertSessionHasNoErrors();

    $add(['cv' => UploadedFile::fake()->createWithContent('cv.pdf', '%PDF-1.4 cv')])->assertSessionHasErrors(['email' => 'Esta persona ya está en el proceso de esta vacante.']);

    expect(Storage::disk(config()->string('filesystems.recruitment_files'))->allFiles())->toBe([]);
});

it('an employee of the company comes in as internal, with the internal source', function (): void {
    $center = WorkCenter::factory()->create(['tenant_id' => $this->a->id]);
    $employee = staffOf($this->a, $center, 1)->first();
    $gone = Employee::factory()->deactivated()->create(['tenant_id' => $this->a->id, 'work_center_id' => $center->id, 'area_id' => $employee->area_id]);
    $add = fn (string $employeeId) => $this->post(route('tenant.recruitment.applications.store', [$this->a, $this->vacancy->id]), ['name' => 'Iván Guerra', 'email' => 'ivan@example.com', 'employee_id' => $employeeId]);

    $add($gone->id)->assertSessionHasErrors(['employee_id' => 'Esa persona ya no trabaja en la empresa.']);
    $add($employee->id)->assertSessionHasNoErrors();

    expect(Application::query()->sole()->only(['employee_id', 'source_id']))->toBe(['employee_id' => $employee->id, 'source_id' => Source::system(SystemSource::InternalCandidate)->id]);
});

it('no room for the CV is a field error in Spanish, and nothing is kept', function (): void {
    $this->mock(StorageGuard::class)->shouldReceive('admit')->andThrow(new StorageQuotaExceeded('full'));

    $this->post(route('tenant.recruitment.applications.store', [$this->a, $this->vacancy->id]), [
        'name' => 'Brenda Castillo', 'email' => 'brenda@example.com', 'source_id' => Source::query()->firstOrFail()->id,
        'cv' => UploadedFile::fake()->createWithContent('cv.pdf', '%PDF-1.4 cv'),
    ])->assertSessionHasErrors(['cv' => 'Tu plan no tiene espacio para este CV. Libera espacio o mejora tu plan.']);

    expect(Application::query()->exists())->toBeFalse()->and(Candidate::query()->exists())->toBeFalse();
});

it('a closed vacancy takes no one by hand', function (): void {
    $this->vacancy->update(['status' => App\Modules\Recruitment\Enums\VacancyStatus::Closed, 'closed_at' => now()]);

    $this->post(route('tenant.recruitment.applications.store', [$this->a, $this->vacancy->id]), ['name' => 'Brenda Castillo', 'email' => 'brenda@example.com', 'source_id' => Source::query()->firstOrFail()->id])
        ->assertSessionHasErrors(['vacancy' => 'Esta vacante está cerrada: ya no recibe candidatos.']);
});

it('a blocked person added by hand is unblocked, with the retention clock started again, and shows on the board', function (): void {
    $candidate = Candidate::factory()->create(['tenant_id' => $this->a->id, 'name' => 'Brenda Castillo', 'email' => 'brenda@example.com', 'blocked_at' => now()->subMonth()]);

    $this->post(route('tenant.recruitment.applications.store', [$this->a, $this->vacancy->id]), ['name' => 'Brenda Castillo', 'email' => 'brenda@example.com', 'source_id' => Source::query()->whereNull('system_key')->firstOrFail()->id])
        ->assertSessionHasNoErrors();

    expect($candidate->refresh()->blocked_at)->toBeNull()
        ->and($candidate->retention_starts_at?->toIso8601String())->toBe(CarbonImmutable::now()->toIso8601String());
    board($this)->assertInertia(fn (Assert $page) => $page->where('lanes.0.cards.0.name', 'Brenda Castillo'));
});

it('a person whose data was cancelled at their request, added by hand, is a new ficha: the cancelled one stays blocked until it is erased', function (): void {
    $cancelled = Candidate::factory()->create(['tenant_id' => $this->a->id, 'name' => 'Brenda Castillo', 'email' => 'brenda@example.com', 'blocked_at' => now()->subDay()]);
    App\Modules\Recruitment\Models\DataRequest::factory()->answered()->create(['tenant_id' => $this->a->id, 'candidate_id' => $cancelled->id, 'type' => 'cancellation', 'outcome' => 'cancelled']);

    $this->post(route('tenant.recruitment.applications.store', [$this->a, $this->vacancy->id]), ['name' => 'Brenda Castillo', 'email' => 'brenda@example.com', 'source_id' => Source::query()->whereNull('system_key')->firstOrFail()->id])
        ->assertSessionHasNoErrors();

    $again = Application::query()->sole()->candidate_id;
    expect($cancelled->refresh()->blocked_at?->toIso8601String())->toBe(now()->subDay()->toIso8601String())
        ->and($again)->not->toBe($cancelled->id)
        ->and(Candidate::query()->findOrFail($again)->only(['email', 'blocked_at', 'possible_duplicate']))->toBe(['email' => 'brenda@example.com', 'blocked_at' => null, 'possible_duplicate' => true]);
});

it('a person with two fichas who cancelled from either, added by hand, is a new one: neither cancelled ficha comes back', function (bool $fromDuplicate): void {
    $first = Candidate::factory()->create(['tenant_id' => $this->a->id, 'name' => 'Brenda Castillo', 'email' => 'brenda@example.com']);
    $second = Candidate::factory()->create(['tenant_id' => $this->a->id, 'name' => 'Brenda C.', 'email' => 'brenda@example.com', 'possible_duplicate' => true]);
    $request = App\Modules\Recruitment\Models\DataRequest::factory()->create(['tenant_id' => $this->a->id, 'candidate_id' => $fromDuplicate ? $second->id : $first->id, 'type' => 'cancellation']);
    resolve(App\Modules\Recruitment\Actions\CancelCandidateData::class)->handle($request, $this->owner->id);
    $blocked = [$first->refresh()->blocked_at, $second->refresh()->blocked_at];

    $this->post(route('tenant.recruitment.applications.store', [$this->a, $this->vacancy->id]), ['name' => 'Brenda Castillo Ríos', 'email' => 'brenda@example.com', 'source_id' => Source::query()->whereNull('system_key')->firstOrFail()->id])
        ->assertSessionHasNoErrors();

    $again = Candidate::query()->findOrFail(Application::query()->sole()->candidate_id);
    expect($blocked)->each->not->toBeNull()
        ->and([$first->refresh()->blocked_at, $second->refresh()->blocked_at])->toEqual($blocked)
        ->and([$first->id, $second->id])->not->toContain($again->id)
        ->and($again->only(['name', 'email', 'blocked_at', 'possible_duplicate']))->toBe(['name' => 'Brenda Castillo Ríos', 'email' => 'brenda@example.com', 'blocked_at' => null, 'possible_duplicate' => true]);
    // Nothing of the cancelled ones is named on the page of the one that came in.
    $this->get(route('tenant.recruitment.candidates.show', [$this->a, $again->id]))->assertInertia(fn (Assert $page) => $page->where('duplicateOf', null));
})->with(['from the duplicate' => [true], 'from the first' => [false]]);

it('a move back to an earlier stage tells the candidate nothing, even when that stage tells', function (): void {
    $back = applicant($this->vacancy, 'Rogelio Cantú', StageType::Interview);
    $returned = applicant($this->vacancy, 'Itzel Garza', StageType::Assessment);
    rejectAll($this, [$returned]);
    Notification::fake();

    moveOnBoard($this, [$back], laneOf($this->vacancy, StageType::Screening))->assertSessionHasNoErrors();
    moveOnBoard($this, [$returned], laneOf($this->vacancy, StageType::Screening))->assertSessionHasNoErrors();

    expect($back->refresh()->pipeline_stage_id)->toBe(laneOf($this->vacancy, StageType::Screening)->id);
    Notification::assertSentOnDemandTimes(StageChanged::class, 0);
});

it('keeps the celular of a candidate added by hand as the public form does: in E.164, and refuses one that is not a number', function (): void {
    $add = fn (string $mobile) => $this->post(route('tenant.recruitment.applications.store', [$this->a, $this->vacancy->id]), [
        'name' => 'Brenda Castillo', 'email' => 'brenda@example.com', 'mobile' => $mobile, 'source_id' => Source::query()->whereNull('system_key')->firstOrFail()->id,
    ]);

    $add('no tengo')->assertSessionHasErrors('mobile');
    $add('81 1234 5678')->assertSessionHasNoErrors();

    expect(Candidate::query()->sole()->mobile)->toBe('+528112345678');
});

it('says the next step of each card from its stage, its interviews and what became of it', function (StageType $type, array $overrides, string $view, array $next, ?Closure $with = null): void {
    $application = applicant($this->vacancy, 'Rogelio Cantú', $type, $overrides);

    if ($with !== null) {
        $with($application);
    }

    $lane = array_search($type, [StageType::Applied, StageType::Screening, StageType::Interview, StageType::Assessment, StageType::Offer, StageType::Hired], true);

    board($this, ['view' => $view])->assertInertia(fn (Assert $page) => $page->where("lanes.{$lane}.cards.0.next", $next));
})->with([
    'screening' => [StageType::Screening, [], 'active', ['text' => 'Por filtrar', 'icon' => 'clock']],
    'screening, late' => [StageType::Screening, ['applied_at' => '2026-11-18 18:00:00'], 'active', ['text' => 'Por filtrar', 'icon' => 'alert']],
    'interview to schedule' => [StageType::Interview, [], 'active', ['text' => 'Entrevista por agendar', 'icon' => 'clock']],
    'interview held' => [StageType::Interview, [], 'active', ['text' => 'Entrevistado el 26 nov, 12:00', 'icon' => 'check'], fn (Application $application) => Interview::factory()->create([
        'tenant_id' => $application->tenant_id, 'application_id' => $application->id, 'starts_at' => now()->subDay()->subHour(), 'ends_at' => now()->subDay(),
    ])],
    'assessment' => [StageType::Assessment, [], 'active', ['text' => 'Evaluación por capturar', 'icon' => 'clock']],
    'offer' => [StageType::Offer, [], 'active', ['text' => 'Oferta en curso', 'icon' => 'mail']],
    'hired' => [StageType::Hired, ['disposition' => Disposition::Hired, 'disposed_at' => now()], 'active', ['text' => 'Contratado', 'icon' => 'hired']],
    'withdrawn' => [StageType::Applied, ['disposition' => Disposition::Withdrawn, 'disposed_at' => now()], 'withdrawn', ['text' => 'Se retiró del proceso', 'icon' => 'withdrawn']],
    'rejected' => [StageType::Screening, [], 'rejected', ['text' => 'Rechazada: Experiencia insuficiente', 'icon' => 'rejected'], fn (Application $application) => $application->update([
        'disposition' => Disposition::Rejected, 'disposed_at' => now(), 'rejection_reason_id' => RejectionReason::query()->where('name', 'Experiencia insuficiente')->valueOrFail('id'),
    ])],
]);

it('heads the board with the vacancy: its openings, where, its range and when it went out', function (): void {
    $center = WorkCenter::factory()->create(['tenant_id' => $this->a->id, 'name' => 'CEDIS Escobedo']);
    $this->vacancy->update(['work_center_id' => $center->id, 'work_mode' => App\Modules\Recruitment\Enums\WorkMode::Onsite, 'salary_min_cents' => 1_800_000, 'salary_max_cents' => 2_200_000, 'salary_unit' => 'MONTH', 'published_at' => '2026-10-28 18:00:00']);
    App\Modules\Recruitment\Models\VacancyOpening::factory()->count(2)->create(['tenant_id' => $this->a->id, 'vacancy_id' => $this->vacancy->id]);
    App\Modules\Recruitment\Models\VacancyOpening::factory()->create(['tenant_id' => $this->a->id, 'vacancy_id' => $this->vacancy->id, 'status' => 'filled']);
    App\Modules\Recruitment\Models\VacancyOpening::factory()->create(['tenant_id' => $this->a->id, 'vacancy_id' => $this->vacancy->id, 'status' => 'cancelled', 'closed_at' => now()]);

    board($this)->assertInertia(fn (Assert $page) => $page->where('vacancy', [
        'id' => $this->vacancy->id, 'title' => 'Técnico de mantenimiento eléctrico', 'status' => 'open', 'seats' => ['filled' => 1, 'total' => 3],
        'place' => 'CEDIS Escobedo · Presencial', 'salary' => ['min' => 1_800_000, 'max' => 2_200_000, 'unit' => 'MONTH'], 'publishedOn' => '2026-10-28', 'closed' => null,
    ]));
});

it('a candidate added by hand is emailed the privacy notice with their personal link, and the notice version is kept', function (): void {
    RecruitmentSetting::query()->update(['privacy_notice_version' => 3, 'ai_enabled' => true]);
    $this->vacancy->update(['ai_enabled' => true]);

    $this->post(route('tenant.recruitment.applications.store', [$this->a, $this->vacancy->id]), [
        'name' => 'Brenda Castillo', 'email' => 'brenda@example.com', 'source_id' => Source::query()->whereNull('system_key')->firstOrFail()->id,
    ])->assertSessionHasNoErrors();

    Notification::assertSentOnDemandTimes(AddedToProcess::class, 1);
    Notification::assertSentOnDemand(AddedToProcess::class, function (AddedToProcess $mail, array $channels, AnonymousNotifiable $to): bool {
        $message = $mail->toMail($to);
        $lines = implode("\n", $message->introLines);

        return $to->routes['mail'] === 'brenda@example.com'
            && $message->subject === 'Aceros del Norte le agregó al proceso de Técnico de mantenimiento eléctrico'
            && $message->greeting === 'Hola, Brenda Castillo'
            && str_contains($lines, 'aviso de privacidad (versión 3)')
            && str_contains($lines, 'Aviso de privacidad para candidatos de Aceros del Norte')
            && str_contains($lines, 'oponerse a que revisen su CV con inteligencia artificial')
            && str_starts_with((string) $message->actionUrl, route('careers.status.show', 'acme').'/');
    });
    $candidate = Candidate::query()->sole();
    expect(App\Modules\Recruitment\Models\CandidateConsent::query()->where('candidate_id', $candidate->id)->orderBy('purpose')->get()->map(fn ($consent): array => [$consent->purpose->value, $consent->notice_version, $consent->revoked_at])->all())
        ->toBe([['ai_assessment_notice', 3, null], ['process', 3, null]]);
});

it('the AI may not assess a candidate added by hand until the notice reached them, nor one who opposed', function (): void {
    Queue::fake();
    RecruitmentSetting::query()->update(['ai_enabled' => true]);
    $this->vacancy->update(['ai_enabled' => true]);
    $source = Source::query()->whereNull('system_key')->firstOrFail()->id;

    $this->post(route('tenant.recruitment.applications.store', [$this->a, $this->vacancy->id]), ['name' => 'Brenda Castillo', 'email' => 'brenda@example.com', 'source_id' => $source]);
    $candidate = Candidate::query()->sole();
    expect($candidate->aiAllowed())->toBeFalse();

    app()->call([Queue::pushed(SendPrivacyNotice::class)->sole(), 'handle']);
    expect($candidate->aiAllowed())->toBeTrue();

    // Opposed once, a later notice never undoes it.
    App\Modules\Recruitment\Models\CandidateConsent::query()->where('candidate_id', $candidate->id)->where('purpose', 'ai_assessment_notice')->update(['revoked_at' => now()]);
    $other = pipelineVacancy($this->a, 'Operador de montacargas');
    $other->update(['ai_enabled' => true]);
    $this->travel(1)->minute();
    $this->post(route('tenant.recruitment.applications.store', [$this->a, $other->id]), ['name' => 'Brenda Castillo', 'email' => 'brenda@example.com', 'source_id' => $source]);
    app()->call([Queue::pushed(SendPrivacyNotice::class)->last(), 'handle']);

    expect($candidate->aiAllowed())->toBeFalse()->and($candidate->opposesAi())->toBeTrue();
});

it('without AI in the company or the vacancy, the notice says nothing of it and the AI stays off', function (): void {
    RecruitmentSetting::query()->update(['ai_enabled' => false]);

    $this->post(route('tenant.recruitment.applications.store', [$this->a, $this->vacancy->id]), [
        'name' => 'Brenda Castillo', 'email' => 'brenda@example.com', 'source_id' => Source::query()->whereNull('system_key')->firstOrFail()->id,
    ])->assertSessionHasNoErrors();

    Notification::assertSentOnDemand(AddedToProcess::class, fn (AddedToProcess $mail, array $channels, AnonymousNotifiable $to): bool => ! str_contains(implode("\n", $mail->toMail($to)->introLines), 'oponerse a que revisen'));
    expect(Candidate::query()->sole()->aiAllowed())->toBeFalse();
});

it('a bulk rejection locks its applications in id order, so two at once never deadlock', function (): void {
    $applications = [applicant($this->vacancy, 'Rogelio Cantú'), applicant($this->vacancy, 'Itzel Garza')];
    $locks = [];
    DB::listen(function (Illuminate\Database\Events\QueryExecuted $query) use (&$locks): void {
        if (str_contains($query->sql, 'for update') && str_contains($query->sql, '"applications"')) {
            $locks[] = $query->sql;
        }
    });

    rejectAll($this, $applications)->assertSessionHasNoErrors();

    expect($locks)->toHaveCount(1)
        ->and($locks[0])->toContain('order by "id" asc for update');
});

it('closing locks the vacancy before its applications, as a hire does, so a close and a hire never cross', function (): void {
    applicant($this->vacancy, 'Rogelio Cantú');
    $locks = [];
    DB::listen(function (Illuminate\Database\Events\QueryExecuted $query) use (&$locks): void {
        if (str_ends_with($query->sql, 'for update')) {
            preg_match('/from "([a-z_]+)"/', $query->sql, $table);
            $locks[] = $table[1] ?? 'other';
        }
    });

    $this->post(route('tenant.recruitment.vacancies.close', [$this->a, $this->vacancy->id]), ['reason' => 'Se canceló el puesto'])->assertSessionHasNoErrors();

    expect($locks)->toBe(['vacancies', 'applications']);
});

it('sums up a closed vacancy: when and why it closed and how its applications ended, opening the rejected ones when none is left in process', function (): void {
    applicant($this->vacancy, 'Rogelio Cantú', StageType::Screening, ['disposition' => Disposition::Closed, 'disposed_at' => now()]);
    applicant($this->vacancy, 'Itzel Garza', StageType::Screening, ['disposition' => Disposition::Withdrawn, 'disposed_at' => now()]);
    $this->vacancy->update(['status' => App\Modules\Recruitment\Enums\VacancyStatus::Closed, 'closed_at' => '2026-11-20 18:00:00', 'close_reason' => 'Se canceló el turno nocturno.']);

    board($this)->assertInertia(fn (Assert $page) => $page
        ->where('view', 'rejected')
        ->where('vacancy.closed', ['on' => '2026-11-20', 'reason' => 'Se canceló el turno nocturno.', 'hired' => 0]));
    board($this, ['view' => 'withdrawn'])->assertInertia(fn (Assert $page) => $page->where('view', 'withdrawn'));
});

it('leaves an open vacancy without a closing summary', function (): void {
    board($this)->assertInertia(fn (Assert $page) => $page->where('view', 'active')->where('vacancy.closed', null));
});

it('the card names the month of the next interview, whichever it is', function (int $month, string $says): void {
    $application = applicant($this->vacancy, 'Daniel Rocha', StageType::Interview);
    $starts = CarbonImmutable::create(2027, $month, 15, 18, 0, 0, 'UTC');
    Interview::factory()->create(['tenant_id' => $this->a->id, 'application_id' => $application->id, 'starts_at' => $starts, 'ends_at' => $starts->addHour()]);

    board($this)->assertInertia(fn (Assert $page) => $page->where('lanes.2.cards.0.next', ['text' => "Entrevista el 15 {$says}, 12:00", 'icon' => 'calendar']));
})->with([[1, 'ene'], [2, 'feb'], [3, 'mar'], [4, 'abr'], [5, 'may'], [6, 'jun'], [7, 'jul'], [8, 'ago'], [9, 'sep'], [10, 'oct'], [11, 'nov'], [12, 'dic']]);

it('shows five cards a lane, and a card is late from its fifth day in the stage', function (): void {
    foreach (range(1, 6) as $n) {
        applicant($this->vacancy, "Persona {$n}", overrides: ['applied_at' => now()->subDays($n === 1 ? 5 : 4)->subMinutes($n)]);
    }

    board($this)->assertInertia(fn (Assert $page) => $page->has('lanes.0.cards', 5)
        ->where('lanes.0.cards.0.days', 5)->where('lanes.0.cards.0.late', true)
        ->where('lanes.0.cards.1.days', 4)->where('lanes.0.cards.1.late', false));
});

it('never moves by hand to the offer nor to the hire', function (StageType $type): void {
    $application = applicant($this->vacancy, 'Rogelio Cantú', StageType::Interview);

    moveOnBoard($this, [$application], laneOf($this->vacancy, $type))
        ->assertSessionHasErrors(['stage_id' => 'A Oferta se llega al enviar la oferta y a Contratados al contratar: no se mueve a mano.']);
    expect($application->refresh()->pipeline_stage_id)->toBe(laneOf($this->vacancy, StageType::Interview)->id);
})->with([StageType::Offer, StageType::Hired]);
