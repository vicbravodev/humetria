<?php

declare(strict_types=1);

use App\Models\AuditEntry;
use App\Modules\Assistant\Models\AiUsage;
use App\Modules\Assistant\Models\TenantAiSettings;
use App\Modules\Recruitment\Actions\AnalyzeVacancy;
use App\Modules\Recruitment\Actions\AssessCandidate;
use App\Modules\Recruitment\Actions\DraftAd;
use App\Modules\Recruitment\Actions\EnsureRecruitmentDefaults;
use App\Modules\Recruitment\Actions\FindOpportunities;
use App\Modules\Recruitment\Actions\ProposeQuestions;
use App\Modules\Recruitment\Actions\SaveInterviewKit;
use App\Modules\Recruitment\Agents\AdWriter;
use App\Modules\Recruitment\Agents\CandidateAssessor;
use App\Modules\Recruitment\Agents\OpportunityAnalyst;
use App\Modules\Recruitment\Agents\QuestionProposer;
use App\Modules\Recruitment\Agents\VacancyAnalyst;
use App\Modules\Recruitment\Enums\ConsentPurpose;
use App\Modules\Recruitment\Enums\CriterionKind;
use App\Modules\Recruitment\Enums\Disposition;
use App\Modules\Recruitment\Enums\StageType;
use App\Modules\Recruitment\Enums\VacancyStatus;
use App\Modules\Recruitment\Models\AiAssessment;
use App\Modules\Recruitment\Models\Application;
use App\Modules\Recruitment\Models\Candidate;
use App\Modules\Recruitment\Models\CandidateConsent;
use App\Modules\Recruitment\Models\CandidateFile;
use App\Modules\Recruitment\Models\Interview;
use App\Modules\Recruitment\Models\InterviewKit;
use App\Modules\Recruitment\Models\JobCriterion;
use App\Modules\Recruitment\Models\KitQuestion;
use App\Modules\Recruitment\Models\PipelineStage;
use App\Modules\Recruitment\Models\RecruitmentSetting;
use App\Modules\Recruitment\Models\Scorecard;
use App\Modules\Recruitment\Models\Vacancy;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Ai\Prompts\AgentPrompt;

mutates(AssessCandidate::class, AnalyzeVacancy::class, DraftAd::class, ProposeQuestions::class, FindOpportunities::class, App\Modules\Recruitment\Support\LiteralText::class, App\Modules\Recruitment\Support\RecruitmentAi::class, App\Modules\Recruitment\Support\VacancyText::class);

// The AI of support (design §6.7): it reads a vacancy, writes a draft of its ad, proposes questions for its kits, finds
// where a closed process got stuck and reads a CV against each criterion with a literal quote. It never decides: no stage,
// no disposition, nothing saved that HR did not accept. It can be turned off per company and per vacancy.

const AI_CV = "Óscar Medina Ruiz\noscar.medina@example.com · 81 2345 6789\nCURP: MERO900315HNLDZS09\nFecha de nacimiento: 15 de marzo de 1990\nEdad: 35 años\nExperiencia\nTécnico electricista en Planta Monterrey, 2018 – 2024.\nConstancia DC-3 vigente a 2027.\nMantenimiento preventivo de montacargas y tableros.";

beforeEach(function (): void {
    $this->travelTo('2026-11-27 18:00:00');
    Notification::fake();
    $this->a = Tenant::factory()->create(['slug' => 'acme']);
    $this->actingAs($this->owner = memberOf($this->a, TenantRole::Owner));
    workIn($this->a);
    resolve(EnsureRecruitmentDefaults::class)->handle();
    RecruitmentSetting::query()->update(['ai_enabled' => true]);
    $this->vacancy = aiVacancy($this->a);
    $this->criteria = collect([
        ['Constancia DC-3 vigente', CriterionKind::Required],
        ['Cinco años programando PLC', CriterionKind::Required],
        ['Mantenimiento de montacargas', CriterionKind::Preferred],
        ['Inglés técnico', CriterionKind::Preferred],
    ])->map(fn (array $row, int $position): JobCriterion => JobCriterion::factory()->create(['tenant_id' => $this->a->id, 'vacancy_id' => $this->vacancy->id, 'text' => $row[0], 'kind' => $row[1], 'position' => $position]));
    $this->candidate = Candidate::factory()->create(['tenant_id' => $this->a->id, 'name' => 'Óscar Medina Ruiz', 'email' => 'oscar.medina@example.com', 'mobile' => '+528123456789']);
    $this->application = Application::factory()->create(['tenant_id' => $this->a->id, 'vacancy_id' => $this->vacancy->id, 'candidate_id' => $this->candidate->id]);
    CandidateFile::factory()->create(['tenant_id' => $this->a->id, 'candidate_id' => $this->candidate->id, 'application_id' => $this->application->id, 'text_status' => 'ok', 'extracted_text' => AI_CV]);
    CandidateConsent::factory()->create(['tenant_id' => $this->a->id, 'candidate_id' => $this->candidate->id, 'purpose' => ConsentPurpose::AiAssessmentNotice, 'notice_version' => 3]);
});

/** An open vacancy with AI, its range and the six stages of the «Estándar» pipeline. */
function aiVacancy(Tenant $tenant, array $attributes = []): Vacancy
{
    $vacancy = Vacancy::factory()->open()->create(['tenant_id' => $tenant->id, 'title' => 'Técnico de mantenimiento eléctrico', 'ai_enabled' => true, 'salary_min_cents' => 1_800_000, 'salary_max_cents' => 2_200_000, 'salary_unit' => 'MONTH', ...$attributes]);

    foreach ([StageType::Applied, StageType::Screening, StageType::Interview, StageType::Assessment, StageType::Offer, StageType::Hired] as $position => $type) {
        PipelineStage::factory()->create(['tenant_id' => $tenant->id, 'vacancy_id' => $vacancy->id, 'pipeline_template_id' => null, 'name' => ucfirst($type->value), 'type' => $type, 'position' => $position]);
    }

    return $vacancy->refresh();
}

/** What the assessor answers: criterion 1 met with a quote of the CV, 2 met with a quote it made up, 3 partial; 4 not said. */
function assessorAnswer(): array
{
    return ['verdicts' => [
        ['criterion' => 1, 'verdict' => 'meets', 'quote' => "Constancia  DC-3\nvigente a 2027."],
        ['criterion' => 2, 'verdict' => 'meets', 'quote' => 'Diez años programando PLC Allen-Bradley.'],
        ['criterion' => 3, 'verdict' => 'partial', 'quote' => 'Mantenimiento preventivo de montacargas'],
        ['criterion' => 9, 'verdict' => 'meets', 'quote' => 'Constancia DC-3 vigente a 2027.'],
    ]];
}

function assessUrl(Application $application): string
{
    return route('tenant.recruitment.applications.assess', ['tenant' => 'acme', 'application' => $application->id]);
}

it('sends the assessor the CV without the name, email, phone, CURP, birth date or age, and the criteria by number', function (): void {
    CandidateAssessor::fake(fn (): array => assessorAnswer());

    resolve(AssessCandidate::class)->handle($this->application, $this->owner->id);

    CandidateAssessor::assertPrompted(fn (AgentPrompt $prompt): bool => str_contains($prompt->prompt, 'Constancia DC-3 vigente a 2027.')
        && str_contains($prompt->prompt, 'Cinco años programando PLC')
        && ! str_contains($prompt->prompt, 'Óscar') && ! str_contains($prompt->prompt, 'Medina') && ! str_contains($prompt->prompt, 'Ruiz')
        && ! str_contains($prompt->prompt, 'oscar.medina@example.com') && ! str_contains($prompt->prompt, '2345 6789')
        && ! str_contains($prompt->prompt, 'MERO900315HNLDZS09') && ! str_contains($prompt->prompt, '1990')
        && ! str_contains($prompt->prompt, '35 años') && ! str_contains($prompt->prompt, $this->criteria[0]->id));
});

it('keeps per criterion the verdict and the literal quote, turns a quote not in the text into no_data and counts only meets', function (): void {
    CandidateAssessor::fake(fn (): array => assessorAnswer());

    $assessment = resolve(AssessCandidate::class)->handle($this->application, $this->owner->id);

    expect($assessment->verdicts)->toBe([
        ['criterion_id' => $this->criteria[0]->id, 'verdict' => 'meets', 'quote' => "Constancia  DC-3\nvigente a 2027."],
        ['criterion_id' => $this->criteria[1]->id, 'verdict' => 'no_data', 'quote' => null],
        ['criterion_id' => $this->criteria[2]->id, 'verdict' => 'partial', 'quote' => 'Mantenimiento preventivo de montacargas'],
        ['criterion_id' => $this->criteria[3]->id, 'verdict' => 'no_data', 'quote' => null],
    ])->and($assessment->met_count)->toBe(1)
        ->and($assessment->criteria_count)->toBe(4)
        ->and($assessment->requested_by_user_id)->toBe($this->owner->id)
        ->and($assessment->model)->not->toBe('')
        ->and(AiUsage::query()->where('agent', 'recruitment_candidate_assessor')->count())->toBe(1);
});

it('turns a verdict without a quote into no_data, whatever it says', function (): void {
    CandidateAssessor::fake(fn (): array => ['verdicts' => [['criterion' => 1, 'verdict' => 'does_not_meet', 'quote' => null], ['criterion' => 2, 'verdict' => 'meets', 'quote' => '  ']]]);

    $assessment = resolve(AssessCandidate::class)->handle($this->application, $this->owner->id);

    expect(array_column($assessment->verdicts, 'verdict'))->toBe(['no_data', 'no_data', 'no_data', 'no_data'])
        ->and($assessment->met_count)->toBe(0);
});

it('never assesses a candidate who opposed, nor one the notice has not reached', function (bool $opposed): void {
    CandidateAssessor::fake()->preventStrayPrompts();
    CandidateConsent::query()->delete();

    if ($opposed) {
        CandidateConsent::factory()->create(['tenant_id' => $this->a->id, 'candidate_id' => $this->candidate->id, 'purpose' => ConsentPurpose::AiAssessmentNotice, 'notice_version' => 3, 'revoked_at' => now()]);
    }

    $this->post(assessUrl($this->application))->assertSessionHasErrors(['ai' => $opposed ? 'Se opuso a la evaluación con IA: su CV no se evalúa.' : 'Aún no le llega el aviso de privacidad que menciona la IA.']);

    CandidateAssessor::assertNeverPrompted();
    expect(AiAssessment::query()->count())->toBe(0);
})->with(['opposed' => [true], 'notice pending' => [false]]);

it('refuses a CV without readable text, before calling the AI', function (string $status, ?string $text): void {
    CandidateAssessor::fake()->preventStrayPrompts();
    // Through the model: the text is stored encrypted.
    CandidateFile::query()->sole()->update(['text_status' => $status, 'extracted_text' => $text]);

    $this->post(assessUrl($this->application))->assertSessionHasErrors(['ai' => 'El CV no tiene texto legible: no se puede evaluar con IA.']);

    CandidateAssessor::assertNeverPrompted();
})->with([
    'unreadable' => ['unreadable', null],
    'still being read' => ['pending', null],
    'nothing left after cleaning' => ['ok', 'Óscar Medina Ruiz'],
]);

it('reads the latest CV of the candidate', function (): void {
    CandidateAssessor::fake(fn (): array => ['verdicts' => []]);
    CandidateFile::factory()->create(['tenant_id' => $this->a->id, 'candidate_id' => $this->candidate->id, 'text_status' => 'ok', 'extracted_text' => 'Versión nueva del currículum con soldadura MIG y más de doscientas letras para que el texto sea legible.', 'created_at' => now()->addMinute()]);

    resolve(AssessCandidate::class)->handle($this->application, $this->owner->id);

    CandidateAssessor::assertPrompted(fn (AgentPrompt $prompt): bool => str_contains($prompt->prompt, 'soldadura MIG') && ! str_contains($prompt->prompt, 'DC-3 vigente a 2027'));
});

it('never changes the stage nor the disposition of the application', function (): void {
    CandidateAssessor::fake(fn (): array => ['verdicts' => [['criterion' => 1, 'verdict' => 'does_not_meet', 'quote' => 'Constancia DC-3 vigente a 2027.']]]);
    $before = $this->application->only(['pipeline_stage_id', 'disposition', 'disposed_at', 'rejection_reason_id']);

    $this->post(assessUrl($this->application))->assertRedirect()->assertSessionHasNoErrors();

    expect($this->application->refresh()->only(['pipeline_stage_id', 'disposition', 'disposed_at', 'rejection_reason_id']))->toEqual($before)
        ->and($this->application->disposition)->toBe(Disposition::Active)
        ->and(App\Modules\Recruitment\Models\StageTransition::query()->count())->toBe(0);
});

it('writes an audit entry per assessment', function (): void {
    CandidateAssessor::fake(fn (): array => assessorAnswer());

    $this->post(assessUrl($this->application))->assertRedirect();
    $this->post(assessUrl($this->application))->assertRedirect();

    $entries = AuditEntry::query()->where('event', 'recruitment.candidate_assessed')->get();
    expect($entries)->toHaveCount(2)
        ->and($entries->pluck('subject_id')->sort()->values()->all())->toBe(AiAssessment::query()->orderBy('id')->pluck('id')->sort()->values()->all())
        ->and($entries[0]->metadata)->toBe(['application_id' => $this->application->id]);
});

it('does nothing and says the AI is off when it is off for Humi, the company or the vacancy', function (Closure $off): void {
    CandidateAssessor::fake()->preventStrayPrompts();
    VacancyAnalyst::fake()->preventStrayPrompts();
    $off($this);

    $this->post(assessUrl($this->application))->assertSessionHasErrors(['ai' => 'La IA está apagada.']);
    $this->post(route('tenant.recruitment.vacancies.ai.analysis', ['tenant' => 'acme', 'vacancy' => $this->vacancy->id]))->assertSessionHasErrors(['ai' => 'La IA está apagada.']);

    CandidateAssessor::assertNeverPrompted();
    VacancyAnalyst::assertNeverPrompted();
    expect(AiAssessment::query()->count())->toBe(0)->and($this->vacancy->refresh()->ai_analysis)->toBeNull();
})->with([
    'Humi off' => [fn ($test) => TenantAiSettings::factory()->create(['tenant_id' => $test->a->id, 'enabled' => false])],
    'company setting off' => [fn () => RecruitmentSetting::query()->update(['ai_enabled' => false])],
    'vacancy off' => [fn ($test) => $test->vacancy->update(['ai_enabled' => false])],
]);

it('throttles the AI per person', function (): void {
    config(['recruitment.rate_limits.ai_per_hour' => 2]);
    CandidateAssessor::fake(fn (): array => ['verdicts' => []]);

    $this->post(assessUrl($this->application))->assertRedirect();
    $this->post(assessUrl($this->application))->assertRedirect();
    $this->post(assessUrl($this->application))->assertTooManyRequests();

    expect(AiAssessment::query()->count())->toBe(2);
});

it('says the AI did not answer, and leaks nothing of the CV to the logs, when the provider fails', function (): void {
    $path = storage_path('logs/recruitment-ai-test.log');
    File::delete($path);
    config(['logging.default' => 'single', 'logging.channels.single.path' => $path]);
    Log::forgetChannel('single');
    Log::forgetChannel('stack');
    CandidateAssessor::fake(fn () => throw new RuntimeException('Provider down: Constancia DC-3 vigente a 2027.'));

    $this->post(assessUrl($this->application))->assertSessionHasErrors(['ai' => 'La IA no respondió. Intenta de nuevo en unos minutos.']);

    $log = File::get($path);
    File::delete($path);
    expect($log)->toContain('recruitment.ai_failed')->toContain(RuntimeException::class)->not->toContain('DC-3')
        ->and(AiAssessment::query()->count())->toBe(0);
});

it('writes no CV text, quote nor name in the logs of an assessment', function (): void {
    $path = storage_path('logs/recruitment-ai-test.log');
    File::delete($path);
    config(['logging.default' => 'single', 'logging.channels.single.path' => $path]);
    Log::forgetChannel('single');
    Log::forgetChannel('stack');
    CandidateAssessor::fake(fn (): array => assessorAnswer());

    $this->post(assessUrl($this->application))->assertRedirect();

    $log = File::get($path);
    File::delete($path);
    expect($log)->toContain('recruitment.candidate_assessed')->not->toContain('DC-3')->not->toContain('Óscar')->not->toContain('montacargas');
});

it('does not find the application of another company to assess', function (): void {
    CandidateAssessor::fake()->preventStrayPrompts();
    $b = Tenant::factory()->create();
    $other = Application::factory()->create(['tenant_id' => $b->id]);

    $this->post(assessUrl($other))->assertNotFound();
});

it('lets only whoever reviews candidates ask for an assessment', function (): void {
    $this->actingAs(memberOf($this->a, TenantRole::Viewer));

    $this->post(assessUrl($this->application))->assertForbidden();
});

it('shows the assessment on the profile and on the card of the board, with «Evaluar de nuevo» offered', function (): void {
    CandidateAssessor::fake(fn (): array => assessorAnswer());
    $this->post(assessUrl($this->application))->assertRedirect();

    $this->get(route('tenant.recruitment.candidates.show', ['tenant' => 'acme', 'candidate' => $this->candidate->id]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('ai.met', 1)->where('ai.of', 4)->where('ai.partial', 1)->where('ai.noData', 2)
            ->where('ai.criteria.0.quote', "Constancia  DC-3\nvigente a 2027.")
            ->where('ai.criteria.1.verdict', 'no_data')
            ->where('aiAssess', 'ready'));

    $board = $this->get(route('tenant.recruitment.vacancies.show', ['tenant' => 'acme', 'vacancy' => $this->vacancy->id]))->viewData('page');
    expect(json_encode($board, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE))->toContain('"score":{"label":"IA · requisitos","met":1,"of":4}');
});

it('tells the profile why the AI cannot assess', function (Closure $setUp, string $state): void {
    $setUp($this);

    $this->get(route('tenant.recruitment.candidates.show', ['tenant' => 'acme', 'candidate' => $this->candidate->id]))
        ->assertInertia(fn (Assert $page) => $page->where('aiAssess', $state));
})->with([
    'off' => [fn ($test) => $test->vacancy->update(['ai_enabled' => false]), 'off'],
    'notice pending' => [fn () => CandidateConsent::query()->delete(), 'notice'],
    'no readable CV' => [fn () => CandidateFile::query()->sole()->update(['text_status' => 'unreadable', 'extracted_text' => null]), 'unreadable'],
]);

it('analyzes the saved vacancy: gaps and phrases with their reason, a phrase not in it kept without it, kept for the editor', function (): void {
    $this->vacancy->update(['description' => 'Buscamos hombre de 25 a 35 años para dar mantenimiento a montacargas.']);
    VacancyAnalyst::fake(fn (): array => ['findings' => [
        ['phrase' => 'Buscamos hombre de 25 a 35 años', 'message' => 'Discrimina por sexo y edad (LFT, art. 133, fr. I).'],
        ['phrase' => 'Excelente presentación', 'message' => 'Puede leerse como apariencia física.'],
        ['phrase' => null, 'message' => 'Ninguna pregunta del kit evalúa «Inglés técnico».', 'criterion' => 4, 'suggestion' => null],
        ['phrase' => null, 'message' => '«Cinco años programando PLC» no dice qué PLC.', 'criterion' => 2, 'suggestion' => '  Cinco años programando PLC Allen-Bradley  '],
        ['phrase' => null, 'message' => 'De un criterio que no existe.', 'criterion' => 9, 'suggestion' => 'Otro.'],
    ]]);

    $this->post(route('tenant.recruitment.vacancies.ai.analysis', ['tenant' => 'acme', 'vacancy' => $this->vacancy->id]))->assertRedirect()->assertSessionHasNoErrors();

    VacancyAnalyst::assertPrompted(fn (AgentPrompt $prompt): bool => str_contains($prompt->prompt, 'Buscamos hombre de 25 a 35 años')
        && str_contains($prompt->prompt, 'Constancia DC-3 vigente') && str_contains($prompt->prompt, 'Rango salarial'));
    $this->get(route('tenant.recruitment.vacancies.edit', ['tenant' => 'acme', 'vacancy' => $this->vacancy->id]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('analysis.analyzedAt', '27 de noviembre de 2026, 12:00')
            ->has('analysis.findings', 5)
            ->where('analysis.findings.0', ['phrase' => 'Buscamos hombre de 25 a 35 años', 'message' => 'Discrimina por sexo y edad (LFT, art. 133, fr. I).', 'criterionId' => null, 'suggestion' => null, 'addressed' => false])
            ->where('analysis.findings.1', ['phrase' => null, 'message' => 'Puede leerse como apariencia física.', 'criterionId' => null, 'suggestion' => null, 'addressed' => false])
            ->where('analysis.findings.2', ['phrase' => null, 'message' => 'Ninguna pregunta del kit evalúa «Inglés técnico».', 'criterionId' => $this->criteria[3]->id, 'suggestion' => null, 'addressed' => false])
            ->where('analysis.findings.3', ['phrase' => null, 'message' => '«Cinco años programando PLC» no dice qué PLC.', 'criterionId' => $this->criteria[1]->id, 'suggestion' => 'Cinco años programando PLC Allen-Bradley', 'addressed' => false])
            ->where('analysis.findings.4', ['phrase' => null, 'message' => 'De un criterio que no existe.', 'criterionId' => null, 'suggestion' => null, 'addressed' => false]));
    expect(AiUsage::query()->where('agent', 'recruitment_vacancy_analyst')->count())->toBe(1);
});

it('warns, without blocking, on publishing a vacancy whose flagged phrases are still in it', function (bool $fixed): void {
    $vacancy = aiVacancy($this->a, ['status' => VacancyStatus::Draft, 'published_at' => null, 'description' => 'Buscamos hombre de 25 a 35 años.']);
    JobCriterion::factory()->create(['tenant_id' => $this->a->id, 'vacancy_id' => $vacancy->id, 'kind' => CriterionKind::Required]);
    VacancyAnalyst::fake(fn (): array => ['findings' => [['phrase' => 'hombre de 25 a 35 años', 'message' => 'Discrimina por sexo y edad.']]]);
    resolve(AnalyzeVacancy::class)->handle($vacancy);

    if ($fixed) {
        $vacancy->update(['description' => 'Buscamos a una persona técnica.']);
    }

    $this->get(route('tenant.recruitment.vacancies.edit', ['tenant' => 'acme', 'vacancy' => $vacancy->id]))
        ->assertInertia(fn (Assert $page) => $page->where('analysis.findings.0.addressed', $fixed));
    $this->post(route('tenant.recruitment.vacancies.open', ['tenant' => 'acme', 'vacancy' => $vacancy->id]))->assertRedirect();

    expect($vacancy->refresh()->status)->toBe(VacancyStatus::Open)
        ->and(session('inertia.flash_data.toast'))->toBe($fixed
            ? ['type' => 'success', 'message' => 'Vacante publicada.']
            : ['type' => 'warning', 'message' => 'Vacante publicada. Revisa el lenguaje antes de publicar: el análisis marcó 1 frase que sigue en la vacante.']);
})->with(['phrase still there' => [false], 'phrase fixed' => [true]]);

it('drafts an ad that HR accepts or discards: nothing is saved', function (): void {
    AdWriter::fake(fn (): array => ['ad' => 'Únete al equipo de mantenimiento del CEDIS.']);
    $before = $this->vacancy->description;

    $this->post(route('tenant.recruitment.vacancies.ai.ad', ['tenant' => 'acme', 'vacancy' => $this->vacancy->id]))->assertRedirect()->assertSessionHasNoErrors();

    AdWriter::assertPrompted(fn (AgentPrompt $prompt): bool => str_contains($prompt->prompt, 'Técnico de mantenimiento eléctrico') && str_contains($prompt->prompt, 'Constancia DC-3 vigente'));
    expect(session('inertia.flash_data.adDraft'))->toBe('Únete al equipo de mantenimiento del CEDIS.')
        ->and($this->vacancy->refresh()->description)->toBe($before);
});

it('proposes kit questions with four anchors per criterion, which HR accepts or edits: nothing is saved', function (): void {
    QuestionProposer::fake(fn (): array => ['questions' => [
        ['criterion' => 1, 'text' => '¿Qué trabajos hizo con su constancia DC-3?', 'anchors' => ['No la tiene', 'La tiene vencida', 'Vigente', 'Vigente y la aplica']],
        ['criterion' => 2, 'text' => 'Describa un programa de PLC que escribió.', 'anchors' => ['Solo tres']],
        ['criterion' => 7, 'text' => 'De un criterio que no existe.', 'anchors' => []],
    ]]);

    $this->post(route('tenant.recruitment.vacancies.ai.questions', ['tenant' => 'acme', 'vacancy' => $this->vacancy->id]))->assertRedirect()->assertSessionHasNoErrors();

    expect(session('inertia.flash_data.kitProposals'))->toBe([
        ['id' => null, 'criterionId' => $this->criteria[0]->id, 'text' => '¿Qué trabajos hizo con su constancia DC-3?', 'anchors' => ['No la tiene', 'La tiene vencida', 'Vigente', 'Vigente y la aplica']],
        ['id' => null, 'criterionId' => $this->criteria[1]->id, 'text' => 'Describa un programa de PLC que escribió.', 'anchors' => SaveInterviewKit::DEFAULT_ANCHORS],
    ])->and(KitQuestion::query()->count())->toBe(0);
});

it('finds the areas of opportunity of a closed vacancy from counts only, never a name nor a note', function (): void {
    $this->vacancy->update(['status' => VacancyStatus::Closed, 'closed_at' => now()]);
    $stage = PipelineStage::query()->where('vacancy_id', $this->vacancy->id)->where('type', StageType::Interview)->sole();
    $kit = InterviewKit::factory()->create(['tenant_id' => $this->a->id, 'pipeline_stage_id' => $stage->id]);
    $question = KitQuestion::factory()->create(['tenant_id' => $this->a->id, 'interview_kit_id' => $kit->id, 'job_criterion_id' => $this->criteria[0]->id]);
    $this->application->update(['pipeline_stage_id' => $stage->id]);
    $interview = Interview::factory()->create(['tenant_id' => $this->a->id, 'application_id' => $this->application->id, 'pipeline_stage_id' => $stage->id]);
    Scorecard::factory()->create(['tenant_id' => $this->a->id, 'interview_id' => $interview->id, 'scores' => [$question->id => 3], 'notes' => 'Nota secreta de Rocío']);
    OpportunityAnalyst::fake(fn (): array => ['findings' => ['Nadie evaluó «Inglés técnico».']]);

    $this->post(route('tenant.recruitment.vacancies.ai.opportunities', ['tenant' => 'acme', 'vacancy' => $this->vacancy->id]))->assertRedirect()->assertSessionHasNoErrors();

    OpportunityAnalyst::assertPrompted(fn (AgentPrompt $prompt): bool => str_contains($prompt->prompt, 'Inglés técnico')
        && ! str_contains($prompt->prompt, 'Óscar') && ! str_contains($prompt->prompt, 'Rocío') && ! str_contains($prompt->prompt, 'Nota secreta'));
    expect(session('inertia.flash_data.opportunities'))->toBe(['Nadie evaluó «Inglés técnico».']);
});

it('offers the areas of opportunity on the board of a closed vacancy with AI, to whoever manages vacancies', function (VacancyStatus $status, bool $ai, bool $offered): void {
    $this->vacancy->update(['status' => $status, 'ai_enabled' => $ai]);

    $this->get(route('tenant.recruitment.vacancies.show', ['tenant' => 'acme', 'vacancy' => $this->vacancy->id]))
        ->assertInertia(fn (Assert $page) => $page->where('aiOpportunities', $offered));
})->with([
    'closed with AI' => [VacancyStatus::Closed, true, true],
    'closed without AI' => [VacancyStatus::Closed, false, false],
    'open' => [VacancyStatus::Open, true, false],
]);

it('finds areas of opportunity only of a closed vacancy', function (): void {
    OpportunityAnalyst::fake()->preventStrayPrompts();

    $this->post(route('tenant.recruitment.vacancies.ai.opportunities', ['tenant' => 'acme', 'vacancy' => $this->vacancy->id]))
        ->assertSessionHasErrors(['ai' => 'Las áreas de oportunidad se buscan al cerrar la vacante.']);
});

it('lets only whoever manages vacancies use the AI of a vacancy', function (string $route): void {
    $this->actingAs(memberOf($this->a, TenantRole::Viewer));

    $this->post(route($route, ['tenant' => 'acme', 'vacancy' => $this->vacancy->id]))->assertForbidden();
})->with(['tenant.recruitment.vacancies.ai.analysis', 'tenant.recruitment.vacancies.ai.ad', 'tenant.recruitment.vacancies.ai.questions', 'tenant.recruitment.vacancies.ai.opportunities']);

it('tells PostHog only the numbers of every recruitment agent, never the CV, the vacancy nor what it answered', function (): void {
    config(['services.posthog.project_token' => 'phc_AbCdEfGhIjKlMnOpQrStUvWxYz0123456789ABCDEFG']);
    Http::fake(['https://us.i.posthog.com/i/v0/e/' => Http::response(['status' => 1])]);
    CandidateAssessor::fake(fn (): array => assessorAnswer());
    VacancyAnalyst::fake(fn (): array => ['findings' => [['phrase' => null, 'message' => 'Sin rango salarial visible.']]]);
    AdWriter::fake(fn (): array => ['ad' => 'Anuncio redactado secreto.']);
    QuestionProposer::fake(fn (): array => ['questions' => []]);
    OpportunityAnalyst::fake(fn (): array => ['findings' => ['Hallazgo secreto.']]);

    resolve(AssessCandidate::class)->handle($this->application, $this->owner->id);
    resolve(AnalyzeVacancy::class)->handle($this->vacancy);
    resolve(DraftAd::class)->handle($this->vacancy);
    resolve(ProposeQuestions::class)->handle($this->vacancy);
    $this->vacancy->update(['status' => VacancyStatus::Closed]);
    resolve(FindOpportunities::class)->handle($this->vacancy);

    $sent = array_values(Http::recorded()->map(fn (array $pair): array => $pair[0]->data())->filter(fn (array $body): bool => $body['event'] === '$ai_generation')->all());
    expect(collect($sent)->pluck('properties.$ai_span_name')->sort()->values()->all())->toBe(['AdWriter', 'CandidateAssessor', 'OpportunityAnalyst', 'QuestionProposer', 'VacancyAnalyst']);

    foreach ($sent as $event) {
        expect($event['properties'])->not->toHaveKey('$ai_input')->not->toHaveKey('$ai_output_choices')
            ->and($event['properties']['$ai_input_tokens'])->toBeInt();
    }

    $body = json_encode($sent, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
    expect($body)->not->toContain('DC-3')->not->toContain('montacargas')->not->toContain('secreto')->not->toContain('Técnico de mantenimiento');
});

it('refuses to assess against a vacancy without criteria, and keeps the first verdict the AI gave for a number', function (): void {
    CandidateAssessor::fake(fn (): array => ['verdicts' => [
        ['criterion' => 1, 'verdict' => 'partial', 'quote' => 'Constancia DC-3 vigente a 2027.'],
        ['criterion' => 1, 'verdict' => 'meets', 'quote' => 'Constancia DC-3 vigente a 2027.'],
    ]]);

    $assessment = resolve(AssessCandidate::class)->handle($this->application, $this->owner->id);
    expect($assessment->verdicts[0]['verdict'])->toBe('partial')->and($assessment->met_count)->toBe(0);

    JobCriterion::query()->delete();
    $this->post(assessUrl($this->application))->assertSessionHasErrors(['ai' => 'La vacante no tiene criterios: agrégalos para evaluar con IA.']);
    CandidateAssessor::assertPromptedTimes(1);
});

it('drops from the analysis a finding without a message, keeps without phrase one that is only a label of the code, and one of the kit', function (): void {
    $stage = PipelineStage::query()->where('vacancy_id', $this->vacancy->id)->where('type', StageType::Interview)->sole();
    $kit = InterviewKit::factory()->create(['tenant_id' => $this->a->id, 'pipeline_stage_id' => $stage->id]);
    KitQuestion::factory()->create(['tenant_id' => $this->a->id, 'interview_kit_id' => $kit->id, 'job_criterion_id' => $this->criteria[0]->id, 'text' => '¿Está casado o piensa tener hijos?']);
    VacancyAnalyst::fake(fn (): array => ['findings' => [
        ['phrase' => 'casado o piensa tener hijos', 'message' => 'Pregunta por estado civil y familia.'],
        ['phrase' => 'sin rango', 'message' => 'Una etiqueta del código.'],
        ['phrase' => null, 'message' => '  '],
    ]]);

    resolve(AnalyzeVacancy::class)->handle($this->vacancy);

    $this->get(route('tenant.recruitment.vacancies.edit', ['tenant' => 'acme', 'vacancy' => $this->vacancy->id]))
        ->assertInertia(fn (Assert $page) => $page->has('analysis.findings', 2)
            ->where('analysis.findings.0', ['phrase' => 'casado o piensa tener hijos', 'message' => 'Pregunta por estado civil y familia.', 'criterionId' => null, 'suggestion' => null, 'addressed' => false])
            ->where('analysis.findings.1', ['phrase' => null, 'message' => 'Una etiqueta del código.', 'criterionId' => null, 'suggestion' => null, 'addressed' => false]));
});

it('refuses an empty ad draft and cuts a long one to what the description takes', function (): void {
    AdWriter::fake([['ad' => '   '], ['ad' => str_repeat('a', 5100)]]);

    $this->post(route('tenant.recruitment.vacancies.ai.ad', ['tenant' => 'acme', 'vacancy' => $this->vacancy->id]))
        ->assertSessionHasErrors(['ai' => 'La IA no propuso un anuncio. Intenta de nuevo.']);

    expect(mb_strlen(resolve(DraftAd::class)->handle($this->vacancy)))->toBe(5000);
});

it('falls back to the starting anchors when one is empty or too long, cuts a long question and refuses without criteria', function (): void {
    QuestionProposer::fake(fn (): array => ['questions' => [
        ['criterion' => 1, 'text' => str_repeat('p', 600), 'anchors' => ['Uno', '', 'Tres', 'Cuatro']],
        ['criterion' => 2, 'text' => 'Otra pregunta.', 'anchors' => ['Uno', 'Dos', 'Tres', str_repeat('x', 121)]],
        ['criterion' => 3, 'text' => '  ', 'anchors' => []],
    ]]);

    $proposed = resolve(ProposeQuestions::class)->handle($this->vacancy);

    expect($proposed)->toHaveCount(2)
        ->and(mb_strlen($proposed[0]['text']))->toBe(500)
        ->and($proposed[0]['anchors'])->toBe(SaveInterviewKit::DEFAULT_ANCHORS)
        ->and($proposed[1]['anchors'])->toBe(SaveInterviewKit::DEFAULT_ANCHORS);

    JobCriterion::query()->delete();
    expect(fn () => resolve(ProposeQuestions::class)->handle($this->vacancy))->toThrow(Illuminate\Validation\ValidationException::class, 'Guarda primero los criterios del perfil: cada pregunta evalúa uno.');
});

it('counts for the opportunities only scorecards sent and questions of the kit, and keeps five findings at most', function (): void {
    $this->vacancy->update(['status' => VacancyStatus::Closed, 'closed_at' => now()]);
    $stage = PipelineStage::query()->where('vacancy_id', $this->vacancy->id)->where('type', StageType::Interview)->sole();
    $kit = InterviewKit::factory()->create(['tenant_id' => $this->a->id, 'pipeline_stage_id' => $stage->id]);
    $question = KitQuestion::factory()->create(['tenant_id' => $this->a->id, 'interview_kit_id' => $kit->id, 'job_criterion_id' => $this->criteria[0]->id]);
    $interview = Interview::factory()->create(['tenant_id' => $this->a->id, 'application_id' => $this->application->id, 'pipeline_stage_id' => $stage->id]);
    Scorecard::factory()->create(['tenant_id' => $this->a->id, 'interview_id' => $interview->id, 'scores' => [$question->id => 3, 'a355a586-0000-4000-8000-000000000000' => 2]]);
    Scorecard::factory()->create(['tenant_id' => $this->a->id, 'interview_id' => $interview->id, 'scores' => [$question->id => 4], 'submitted_at' => null]);
    OpportunityAnalyst::fake(fn (): array => ['findings' => ['1', '2', '3', '4', '5', '6']]);

    $found = resolve(FindOpportunities::class)->handle($this->vacancy);

    expect($found)->toBe(['1', '2', '3', '4', '5']);
    OpportunityAnalyst::assertPrompted(fn (AgentPrompt $prompt): bool => str_contains($prompt->prompt, '{"criterio":"Constancia DC-3 vigente","calificaciones":1}')
        && str_contains($prompt->prompt, '{"criterio":"Cinco años programando PLC","calificaciones":0}'));
});

it('keeps no assessment when its audit entry cannot be written', function (): void {
    CandidateAssessor::fake(fn (): array => assessorAnswer());
    AuditEntry::creating(fn () => throw new RuntimeException('audit down'));

    expect(fn () => resolve(AssessCandidate::class)->handle($this->application, $this->owner->id))->toThrow(RuntimeException::class, 'audit down');

    expect(AiAssessment::query()->count())->toBe(0);
});

it('takes as evidence only a quote of twelve letters or more, whole words, that is not a mark of the cleaner', function (string $quote, string $verdict): void {
    CandidateFile::query()->sole()->update(['extracted_text' => AI_CV."\nFecha: 3 de mayo de 2020."]);
    CandidateAssessor::fake(fn (): array => ['verdicts' => [['criterion' => 1, 'verdict' => 'meets', 'quote' => $quote]]]);

    $assessment = resolve(AssessCandidate::class)->handle($this->application, $this->owner->id);

    expect($assessment->verdicts[0]['verdict'])->toBe($verdict);
})->with([
    'a dot' => ['.', 'no_data'],
    'a short word' => ['de', 'no_data'],
    'one word under twelve letters' => ['Experiencia', 'no_data'],
    'a mark of the cleaner' => ['[fecha]', 'no_data'],
    'marks with a short word' => ['[nombre] [fecha] de [edad]', 'no_data'],
    'the middle of a word' => ['onstancia DC-3 vigente a 202', 'no_data'],
    'a real quote' => ['Constancia DC-3 vigente a 2027.', 'meets'],
]);

it('flags short discriminatory phrases of whole words, and warns for them on publishing', function (string $phrase): void {
    $this->vacancy->update(['description' => 'Solo hombres, casado, sin tatuajes. Ninguna mujer en el turno.']);
    VacancyAnalyst::fake(fn (): array => ['findings' => [['phrase' => $phrase, 'message' => 'Discrimina (LFT, art. 133, fr. I).']]]);

    resolve(AnalyzeVacancy::class)->handle($this->vacancy);

    expect(array_column($this->vacancy->refresh()->ai_analysis['findings'] ?? [], 'phrase'))->toBe([$phrase])
        ->and(resolve(App\Modules\Recruitment\Support\VacancyText::class)->unaddressed($this->vacancy))->toBe(1);
})->with(['mujer', 'casado', 'Solo hombres', 'sin tatuajes']);

it('keeps a finding whose phrase is not in the vacancy, without the phrase, so it offers no action and warns for nothing', function (string $phrase): void {
    $this->vacancy->update(['description' => 'Buscamos hombre de 25 a 35 años para la planta [fecha].']);
    VacancyAnalyst::fake(fn (): array => ['findings' => [['phrase' => $phrase, 'message' => 'Revisa esta parte.']]]);

    resolve(AnalyzeVacancy::class)->handle($this->vacancy);

    expect($this->vacancy->refresh()->ai_analysis['findings'] ?? [])->toEqual([['phrase' => null, 'message' => 'Revisa esta parte.', 'criterion_id' => null, 'suggestion' => null]])
        ->and(resolve(App\Modules\Recruitment\Support\VacancyText::class)->unaddressed($this->vacancy))->toBe(0);
})->with([
    'not in it' => ['Excelente presentación'],
    'only a mark of the cleaner' => ['[fecha]'],
    'cut from inside a word' => ['uscamos hombre'],
    'only digits' => ['25'],
]);

it('finds a flagged phrase of the vacancy whatever its case, and warns for it', function (string $written, string $flagged): void {
    $this->vacancy->update(['description' => "Requisito: {$written} para el turno de noche."]);
    VacancyAnalyst::fake(fn (): array => ['findings' => [['phrase' => $flagged, 'message' => 'Discrimina por sexo (LFT, art. 133, fr. I).']]]);

    resolve(AnalyzeVacancy::class)->handle($this->vacancy);

    expect(array_column($this->vacancy->refresh()->ai_analysis['findings'] ?? [], 'phrase'))->toBe([$flagged])
        ->and(resolve(App\Modules\Recruitment\Support\VacancyText::class)->unaddressed($this->vacancy))->toBe(1);
})->with([
    'lowercase phrase, mixed-case text' => ['Solo HOMBRES', 'solo hombres'],
    'uppercase phrase, lowercase text' => ['solo hombres', 'SOLO HOMBRES'],
]);

it('takes as a quote of the CV a phrase of twelve letters, never one of eleven', function (string $quote, bool $taken): void {
    expect(App\Modules\Recruitment\Support\LiteralText::quoted('Constancia abcdefghijkl vigente.', $quote))->toBe($taken);
})->with(['twelve letters' => ['abcdefghijkl', true], 'eleven letters' => ['bcdefghijkl', false]]);
