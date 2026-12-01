<?php

declare(strict_types=1);

use App\Modules\Billing\Contracts\StorageGuard;
use App\Modules\Billing\Exceptions\StorageQuotaExceeded;
use App\Modules\Recruitment\Actions\Apply;
use App\Modules\Recruitment\Actions\EnsureRecruitmentDefaults;
use App\Modules\Recruitment\Enums\ConsentPurpose;
use App\Modules\Recruitment\Enums\Disposition;
use App\Modules\Recruitment\Enums\QuestionType;
use App\Modules\Recruitment\Enums\StageType;
use App\Modules\Recruitment\Enums\SystemSource;
use App\Modules\Recruitment\Enums\TransitionEvent;
use App\Modules\Recruitment\Enums\VacancyAudience;
use App\Modules\Recruitment\Enums\VacancyStatus;
use App\Modules\Recruitment\Http\Middleware\GuardApplication;
use App\Modules\Recruitment\Http\Requests\ApplyRequest;
use App\Modules\Recruitment\Models\Application;
use App\Modules\Recruitment\Models\Candidate;
use App\Modules\Recruitment\Models\CandidateConsent;
use App\Modules\Recruitment\Models\CandidateFile;
use App\Modules\Recruitment\Models\PipelineStage;
use App\Modules\Recruitment\Models\RecruitmentSetting;
use App\Modules\Recruitment\Models\Source;
use App\Modules\Recruitment\Models\StageTransition;
use App\Modules\Recruitment\Models\Vacancy;
use App\Modules\Recruitment\Models\VacancyQuestion;
use App\Modules\Recruitment\Notifications\ApplicationReceived;
use App\Modules\Recruitment\Support\AddressKey;
use App\Modules\Recruitment\Support\ApplicantFiles;
use App\Modules\Recruitment\Support\ApplicationTicket;
use App\Modules\Tenancy\Contracts\CompanyModules;
use App\Modules\Tenancy\Enums\TenantRestriction;
use App\Modules\Tenancy\Models\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;

mutates(Apply::class, ApplicantFiles::class, ApplyRequest::class, GuardApplication::class, ApplicationTicket::class, App\Modules\Recruitment\Jobs\ApplicationReceived::class);

// A candidate applies from the public page of a vacancy, without an account: a signed ticket stands for the forgery token,
// a hidden field catches bots and every address has its limit. One person per email in the company, never overwritten.

const APPLICANT_EMAIL = 'rogelio.cantu@example.com';

beforeEach(function (): void {
    $this->travelTo('2026-11-27 18:00:00');
    Storage::fake(config()->string('filesystems.recruitment_files'));
    Notification::fake();
    $this->tenant = Tenant::factory()->create(['slug' => 'acme', 'trade_name' => 'Acme Industrial']);
    workIn($this->tenant);
    resolve(EnsureRecruitmentDefaults::class)->handle()->update(['privacy_notice_version' => 3]);
    $this->vacancy = applyVacancy($this->tenant, 'tecnico', 'Técnico electricista');
    $this->shifts = VacancyQuestion::factory()->create([
        'tenant_id' => $this->tenant->id, 'vacancy_id' => $this->vacancy->id, 'text' => '¿Puede rolar turnos?', 'type' => QuestionType::YesNo,
        'knockout' => true, 'knockout_answer' => ['yes'], 'position' => 0,
    ]);
});

/** An open public vacancy of the company with its own applied stage, as CreateVacancy leaves it. */
function applyVacancy(Tenant $tenant, string $slug, string $title, array $attributes = []): Vacancy
{
    $vacancy = Vacancy::factory()->open()->create(['tenant_id' => $tenant->id, 'slug' => $slug, 'title' => $title, ...$attributes]);
    PipelineStage::factory()->create(['tenant_id' => $tenant->id, 'vacancy_id' => $vacancy->id, 'pipeline_template_id' => null, 'type' => StageType::Applied, 'name' => 'Postulación', 'position' => 0]);
    PipelineStage::factory()->create(['tenant_id' => $tenant->id, 'vacancy_id' => $vacancy->id, 'pipeline_template_id' => null, 'type' => StageType::Screening, 'name' => 'Filtro', 'position' => 1]);

    return $vacancy;
}

/** A ticket of the vacancy's page, opened as long ago as a person takes to fill the form. */
function applicationTicket(Vacancy $vacancy): string
{
    $ticket = resolve(ApplicationTicket::class)->issue($vacancy->id);
    test()->travel(30)->seconds();

    return $ticket;
}

function cvFixture(string $file = 'cv.pdf', string $name = 'CV-Rogelio-Cantu.pdf'): UploadedFile
{
    return UploadedFile::fake()->createWithContent($name, (string) file_get_contents(base_path("tests/Fixtures/recruitment/{$file}")));
}

/** @return array<string, mixed> */
function applicationForm(Vacancy $vacancy, array $overrides = []): array
{
    $question = VacancyQuestion::query()->withoutGlobalScopes()->where('vacancy_id', $vacancy->id)->where('knockout', true)->value('id');

    return [
        'ticket' => applicationTicket($vacancy),
        'name' => 'Rogelio Cantú Villarreal',
        'email' => ' Rogelio.Cantu@Example.com ',
        'mobile' => '81 1234 5678',
        'cv' => cvFixture(),
        'answers' => is_string($question) ? [$question => 'yes'] : [],
        'consent_process' => '1',
        ...$overrides,
    ];
}

function applyTo(array $form, string $vacancy = 'tecnico', string $company = 'acme', string $address = '198.51.100.7'): TestResponse
{
    return test()->withServerVariables(['REMOTE_ADDR' => $address])->post("/empleos/{$company}/{$vacancy}", $form, ['Accept' => 'application/json', 'Sec-Fetch-Site' => 'same-origin']);
}

function storedCandidate(): Candidate
{
    return Candidate::query()->withoutGlobalScopes()->where('email', APPLICANT_EMAIL)->where('possible_duplicate', false)->sole();
}

function nothingWasStored(): void
{
    expect(Candidate::query()->withoutGlobalScopes()->count())->toBe(0)
        ->and(Application::query()->withoutGlobalScopes()->count())->toBe(0)
        ->and(CandidateFile::query()->withoutGlobalScopes()->count())->toBe(0)
        ->and(CandidateConsent::query()->withoutGlobalScopes()->count())->toBe(0)
        ->and(StageTransition::query()->withoutGlobalScopes()->count())->toBe(0)
        ->and(Storage::disk(config()->string('filesystems.recruitment_files'))->allFiles())->toBe([]);
    Notification::assertNothingSent();
}

it('a valid application creates candidate, application, consents and CV and emails its confirmation', function (): void {
    // The personal link of the email is Tarea 14's: its assertion moves there.
    applyTo(applicationForm($this->vacancy, ['talent_pool' => '1']))->assertCreated()->assertExactJson(['received' => true]);

    $candidate = storedCandidate();
    $application = Application::query()->withoutGlobalScopes()->sole();
    $cv = CandidateFile::query()->withoutGlobalScopes()->sole();
    $careersPage = Source::query()->withoutGlobalScopes()->where('tenant_id', $this->tenant->id)->where('system_key', SystemSource::CareersPage)->sole();

    expect($candidate->only(['tenant_id', 'name', 'mobile', 'blocked_at']))->toBe(['tenant_id' => $this->tenant->id, 'name' => 'Rogelio Cantú Villarreal', 'mobile' => '+528112345678', 'blocked_at' => null])
        ->and($application->candidate_id)->toBe($candidate->id)
        ->and($application->vacancy_id)->toBe($this->vacancy->id)
        ->and(PipelineStage::query()->withoutGlobalScopes()->find($application->pipeline_stage_id)?->type)->toBe(StageType::Applied)
        ->and($application->source_id)->toBe($careersPage->id)
        ->and($application->disposition)->toBe(Disposition::Active)
        ->and($application->answers)->toBe([$this->shifts->id => 'yes'])
        ->and($application->knockout_failed_at)->toBeNull()
        ->and($application->applied_at->toIso8601String())->toBe(now()->toIso8601String())
        ->and($cv->only(['candidate_id', 'application_id', 'kind', 'mime', 'original_name', 'text_status']))->toBe([
            'candidate_id' => $candidate->id, 'application_id' => $application->id, 'kind' => 'cv', 'mime' => 'application/pdf', 'original_name' => 'CV-Rogelio-Cantu.pdf', 'text_status' => 'ok',
        ])
        ->and($cv->extracted_text)->toBeString()->not->toBe('')
        ->and(Storage::disk(config()->string('filesystems.recruitment_files'))->exists($cv->path))->toBeTrue()
        ->and(CandidateConsent::query()->withoutGlobalScopes()->orderBy('purpose')->get()->map(fn (CandidateConsent $consent): array => [$consent->purpose, $consent->notice_version, $consent->revoked_at])->all())
        ->toBe([[ConsentPurpose::Process, 3, null], [ConsentPurpose::TalentPool, 3, null]])
        ->and(StageTransition::query()->withoutGlobalScopes()->get()->map(fn (StageTransition $move): array => $move->only(['vacancy_id', 'application_id', 'event', 'from_type', 'to_type', 'from_stage_id', 'to_stage_id', 'source_id', 'actor_key']))->all())
        ->toBe([['vacancy_id' => $this->vacancy->id, 'application_id' => $application->id, 'event' => TransitionEvent::Applied, 'from_type' => null, 'to_type' => StageType::Applied, 'from_stage_id' => null, 'to_stage_id' => $application->pipeline_stage_id, 'source_id' => $careersPage->id, 'actor_key' => 'candidate']]);

    Notification::assertSentOnDemandTimes(ApplicationReceived::class, 1);
    Notification::assertSentOnDemand(ApplicationReceived::class, function (ApplicationReceived $mail, array $channels, AnonymousNotifiable $to): bool {
        $message = $mail->toMail($to);

        return $to->routes['mail'] === APPLICANT_EMAIL
            && $message->subject === 'Recibimos su postulación a Técnico electricista'
            && $message->greeting === 'Hola, Rogelio Cantú Villarreal'
            && str_contains(implode(' ', $message->introLines), 'Gracias por postularse a Técnico electricista en Acme Industrial.')
            && $message->viewData['company']->tradeName === 'Acme Industrial'
            && $message->viewData['formal'] === true;
    });
});

it('writes the email from the text the company set for it', function (): void {
    $setting = RecruitmentSetting::query()->withoutGlobalScopes()->where('tenant_id', $this->tenant->id)->sole();
    $setting->update(['email_templates' => [...$setting->email_templates, 'received' => ['subject' => '{{empresa}} recibió su CV', 'body' => "Estimado {{candidato}}:\n\nPronto sabrá de {{vacante}}."]]]);

    applyTo(applicationForm($this->vacancy))->assertCreated();

    Notification::assertSentOnDemand(ApplicationReceived::class, function (ApplicationReceived $mail, array $channels, AnonymousNotifiable $to): bool {
        $message = $mail->toMail($to);

        return $message->subject === 'Acme Industrial recibió su CV' && $message->greeting === 'Estimado Rogelio Cantú Villarreal' && $message->introLines === ['Pronto sabrá de Técnico electricista.'];
    });
});

// I2 (final review): the public form proves nothing about who sends it. A known email never writes onto its candidate: not
// their CV, not their consents (an opposition to the AI stays), not their personal link.
it('same email twice to the same vacancy keeps one application and adds nothing to it, nor emails a new link', function (): void {
    applyTo(applicationForm($this->vacancy))->assertCreated();
    $first = Application::query()->withoutGlobalScopes()->sole();
    $consents = CandidateConsent::query()->withoutGlobalScopes()->count();

    applyTo(applicationForm($this->vacancy, [
        'name' => 'Alguien Más', 'email' => 'ROGELIO.CANTU@example.com', 'mobile' => '55 9999 8888',
        'cv' => cvFixture('cv.docx', 'CV-nuevo.docx'), 'answers' => [$this->shifts->id => 'no'],
    ]))->assertCreated()->assertExactJson(['received' => true]);

    $candidate = storedCandidate();

    expect(Candidate::query()->withoutGlobalScopes()->count())->toBe(1)
        ->and($candidate->name)->toBe('Rogelio Cantú Villarreal')
        ->and($candidate->mobile)->toBe('+528112345678')
        ->and(Application::query()->withoutGlobalScopes()->sole()->only(['id', 'answers', 'knockout_failed_at']))->toBe(['id' => $first->id, 'answers' => [$this->shifts->id => 'yes'], 'knockout_failed_at' => null])
        ->and(CandidateFile::query()->withoutGlobalScopes()->pluck('original_name')->all())->toBe(['CV-Rogelio-Cantu.pdf'])
        ->and(CandidateConsent::query()->withoutGlobalScopes()->count())->toBe($consents)
        ->and(StageTransition::query()->withoutGlobalScopes()->count())->toBe(1)
        ->and(Storage::disk(config()->string('filesystems.recruitment_files'))->allFiles())->toHaveCount(1);

    Notification::assertSentOnDemandTimes(ApplicationReceived::class, 1);
});

it('applying again to a vacancy after withdrawing, or after the retention blocked them, is received as a new application of a possible duplicate', function (array $earlier): void {
    applyTo(applicationForm($this->vacancy))->assertCreated();
    $first = Application::query()->withoutGlobalScopes()->sole();
    $first->update(array_intersect_key($earlier, ['disposition' => true, 'disposed_at' => true]));
    Candidate::query()->withoutGlobalScopes()->whereKey($first->candidate_id)->update(array_intersect_key($earlier, ['blocked_at' => true]));

    applyTo(applicationForm($this->vacancy, ['cv' => cvFixture('cv.docx', 'CV-nuevo.docx')]))->assertCreated()->assertExactJson(['received' => true]);

    $again = Application::query()->withoutGlobalScopes()->whereKeyNot($first->id)->sole();
    expect($again->disposition)->toBe(Disposition::Active)
        ->and(Candidate::query()->withoutGlobalScopes()->findOrFail($again->candidate_id)->possible_duplicate)->toBeTrue()
        ->and(CandidateFile::query()->withoutGlobalScopes()->where('application_id', $again->id)->pluck('original_name')->all())->toBe(['CV-nuevo.docx']);
    Notification::assertSentOnDemandTimes(ApplicationReceived::class, 2);
})->with([
    'withdrawn' => [['disposition' => Disposition::Withdrawn, 'disposed_at' => '2026-11-27 18:00:00']],
    'blocked by the retention' => [['blocked_at' => '2026-11-27 18:00:00']],
]);

it('applying again to a vacancy whose process ended for them, rejected or hired, still records nothing more', function (Disposition $disposition): void {
    applyTo(applicationForm($this->vacancy))->assertCreated();
    Application::query()->withoutGlobalScopes()->update(['disposition' => $disposition, 'disposed_at' => now()]);

    applyTo(applicationForm($this->vacancy))->assertCreated()->assertExactJson(['received' => true]);

    expect(Application::query()->withoutGlobalScopes()->count())->toBe(1)->and(Candidate::query()->withoutGlobalScopes()->count())->toBe(1);
})->with([Disposition::Rejected, Disposition::Hired]);

it('an application with the email of a known candidate never touches them: it is a new candidate, flagged as a possible duplicate', function (): void {
    RecruitmentSetting::query()->withoutGlobalScopes()->where('tenant_id', $this->tenant->id)->update(['ai_enabled' => true]);
    $this->vacancy->update(['ai_enabled' => true]);
    applyTo(applicationForm($this->vacancy, ['opposes_ai' => '1']))->assertCreated();
    $known = storedCandidate();
    $cv = CandidateFile::query()->withoutGlobalScopes()->sole();
    $link = App\Modules\Recruitment\Models\CandidateAccessToken::query()->withoutGlobalScopes()->where('candidate_id', $known->id)->get(['id', 'token_hash', 'used_at'])->toArray();
    $other = applyVacancy($this->tenant, 'operador', 'Operador', ['ai_enabled' => true]);

    applyTo(applicationForm($other, ['name' => 'Alguien Más', 'cv' => cvFixture('cv.docx', 'CV-ajeno.docx')]), 'operador')->assertCreated()->assertExactJson(['received' => true]);

    $duplicate = Candidate::query()->withoutGlobalScopes()->where('possible_duplicate', true)->sole();
    expect($known->refresh()->only(['name', 'mobile', 'possible_duplicate']))->toBe(['name' => 'Rogelio Cantú Villarreal', 'mobile' => '+528112345678', 'possible_duplicate' => false])
        ->and($known->opposesAi())->toBeTrue()
        ->and(CandidateFile::query()->withoutGlobalScopes()->where('candidate_id', $known->id)->pluck('id')->all())->toBe([$cv->id])
        ->and(App\Modules\Recruitment\Models\CandidateAccessToken::query()->withoutGlobalScopes()->where('candidate_id', $known->id)->get(['id', 'token_hash', 'used_at'])->toArray())->toBe($link)
        ->and(Application::query()->withoutGlobalScopes()->where('candidate_id', $known->id)->pluck('vacancy_id')->all())->toBe([$this->vacancy->id])
        ->and($duplicate->only(['name', 'email']))->toBe(['name' => 'Alguien Más', 'email' => APPLICANT_EMAIL])
        ->and(Application::query()->withoutGlobalScopes()->where('candidate_id', $duplicate->id)->sole()->vacancy_id)->toBe($other->id)
        ->and(CandidateFile::query()->withoutGlobalScopes()->where('candidate_id', $duplicate->id)->sole()->original_name)->toBe('CV-ajeno.docx');

    // Whoever sent it gets the normal confirmation.
    Notification::assertSentOnDemandTimes(ApplicationReceived::class, 2);
});

it('the response is identical whether the email existed or not', function (): void {
    $known = Candidate::factory()->create(['tenant_id' => $this->tenant->id, 'email' => 'conocida@example.com', 'name' => 'Conocida']);
    applyVacancy($this->tenant, 'operador', 'Operador');

    $new = applyTo(applicationForm($this->vacancy));
    $existing = applyTo(applicationForm(Vacancy::query()->withoutGlobalScopes()->where('slug', 'operador')->sole(), ['email' => $known->email]), 'operador');

    expect($existing->status())->toBe($new->status())->toBe(201)
        ->and($existing->getContent())->toBe($new->getContent())
        ->and(Candidate::query()->withoutGlobalScopes()->find($known->id)?->name)->toBe('Conocida');
});

it('a blocked candidate stays blocked when someone applies with their email: the application is a new candidate', function (): void {
    $blocked = Candidate::factory()->create([
        'tenant_id' => $this->tenant->id, 'email' => APPLICANT_EMAIL, 'name' => 'Rogelio Cantú',
        'blocked_at' => CarbonImmutable::parse('2026-11-01 12:00:00'), 'retention_starts_at' => CarbonImmutable::parse('2026-05-01 12:00:00'),
    ]);

    applyTo(applicationForm($this->vacancy))->assertCreated();

    expect($blocked->refresh()->blocked_at?->toIso8601String())->toBe('2026-11-01T12:00:00+00:00')
        ->and($blocked->retention_starts_at?->toIso8601String())->toBe('2026-05-01T12:00:00+00:00')
        ->and(Application::query()->withoutGlobalScopes()->sole()->candidate_id)->toBe(Candidate::query()->withoutGlobalScopes()->where('possible_duplicate', true)->sole()->id);
});

it('the same email to another vacancy is a second candidate, flagged for RH to merge', function (): void {
    $other = applyVacancy($this->tenant, 'operador', 'Operador');

    applyTo(applicationForm($this->vacancy))->assertCreated();
    applyTo(applicationForm($other), 'operador')->assertCreated();

    expect(Candidate::query()->withoutGlobalScopes()->count())->toBe(2)
        ->and(Application::query()->withoutGlobalScopes()->where('candidate_id', storedCandidate()->id)->sole()->vacancy_id)->toBe($this->vacancy->id)
        ->and(Candidate::query()->withoutGlobalScopes()->where('possible_duplicate', true)->count())->toBe(1)
        ->and(StageTransition::query()->withoutGlobalScopes()->count())->toBe(2);
});

it('the same email in another company is another candidate there', function (): void {
    $other = Tenant::factory()->create(['slug' => 'otra']);
    workIn($other);
    resolve(EnsureRecruitmentDefaults::class)->handle();
    applyVacancy($other, 'tecnico', 'Técnico');

    applyTo(applicationForm($this->vacancy))->assertCreated();
    applyTo(applicationForm(Vacancy::query()->withoutGlobalScopes()->where('tenant_id', $other->id)->sole()), company: 'otra')->assertCreated();

    expect(Candidate::query()->withoutGlobalScopes()->where('email', APPLICANT_EMAIL)->pluck('tenant_id')->sort()->values()->all())
        ->toBe(collect([$this->tenant->id, $other->id])->sort()->values()->all());
});

it('a closed vacancy returns 410 and creates nothing', function (VacancyStatus $status): void {
    $this->vacancy->update(['status' => $status]);

    // Before anything of the form is read: an empty one gets the same answer.
    applyTo(applicationForm($this->vacancy))->assertStatus(410)->assertExactJson(['message' => 'Esta vacante ya no recibe postulaciones.']);
    applyTo([])->assertStatus(410);

    nothingWasStored();
})->with([VacancyStatus::Closed, VacancyStatus::Paused]);

it('answers 404 to a vacancy never published, only internal, unknown or of another company', function (string $case): void {
    $other = Tenant::factory()->create(['slug' => 'otra']);
    applyVacancy($other, 'ajena', 'Ajena');
    applyVacancy($this->tenant, 'interna', 'Interna', ['audience' => VacancyAudience::Internal]);
    applyVacancy($this->tenant, 'borrador', 'Borrador', ['status' => VacancyStatus::Draft, 'published_at' => null]);

    $slug = ['draft' => 'borrador', 'internal' => 'interna', 'unknown' => 'no-existe', 'other company' => 'ajena'][$case];

    applyTo([], $slug)->assertNotFound();

    nothingWasStored();
})->with(['draft', 'internal', 'unknown', 'other company']);

it('a company without Recruitment, or with it stopped, gets 404 and nothing is stored', function (string $case): void {
    $form = applicationForm($this->vacancy);

    match ($case) {
        'without the module' => resolve(CompanyModules::class)->syncPlan($this->tenant->id, ['attendance'], CarbonImmutable::now(config('app.display_timezone'))),
        'suspended' => $this->tenant->forceFill(['restriction' => TenantRestriction::Suspended, 'restriction_reason' => 'Suspendida', 'restricted_at' => now()])->save(),
    };

    applyTo($form)->assertNotFound();

    nothingWasStored();
})->with(['without the module', 'suspended']);

it('missing process consent fails', function (): void {
    $form = applicationForm($this->vacancy);
    unset($form['consent_process']);

    applyTo($form)->assertUnprocessable()->assertJsonValidationErrors(['consent_process' => 'Para postularse, acepte que usen sus datos para este proceso de selección.']);
    applyTo(applicationForm($this->vacancy, ['consent_process' => '0']))->assertUnprocessable()->assertJsonValidationErrors('consent_process');

    nothingWasStored();
});

it('asks for a name, a valid email and a CV, and a phone only if it is one', function (): void {
    $form = applicationForm($this->vacancy, ['name' => '  ', 'email' => 'no-es-correo', 'mobile' => '123']);
    unset($form['cv']);

    applyTo($form)->assertUnprocessable()->assertJsonValidationErrors(['name', 'email', 'mobile', 'cv' => 'Suba su CV en PDF o Word.']);
    applyTo(applicationForm($this->vacancy, ['cv' => UploadedFile::fake()->create('cv.pdf', 10 * 1024 + 1, 'application/pdf')]))->assertUnprocessable()
        ->assertJsonValidationErrors(['cv' => 'El archivo debe pesar como máximo 10 MB.']);
    applyTo(applicationForm($this->vacancy, ['mobile' => '']))->assertCreated();

    expect(storedCandidate()->mobile)->toBeNull();
});

it('refuses a CV that is not a PDF or a Word document, whatever its name', function (): void {
    applyTo(applicationForm($this->vacancy, ['cv' => UploadedFile::fake()->createWithContent('cv.pdf', 'GIF89a not a pdf')]))
        ->assertUnprocessable()->assertJsonValidationErrors(['cv' => 'El archivo debe ser un PDF o un documento de Word (.docx).']);

    nothingWasStored();
});

it('says so on the CV when the company has no room left for files, and stores nothing', function (): void {
    $this->mock(StorageGuard::class)->shouldReceive('admit')->andThrow(new StorageQuotaExceeded('full'));

    applyTo(applicationForm($this->vacancy))->assertUnprocessable()
        ->assertJsonValidationErrors(['cv' => 'Por ahora no podemos recibir su CV. Inténtelo de nuevo más tarde.']);

    nothingWasStored();
});

it('discards the stored CV when the application could not be written, and stores nothing', function (): void {
    Application::creating(fn () => throw new RuntimeException('down'));

    applyTo(applicationForm($this->vacancy))->assertServerError();

    nothingWasStored();
});

it('keeps a CV without readable text as unreadable', function (): void {
    applyTo(applicationForm($this->vacancy, ['cv' => cvFixture('scanned.pdf')]))->assertCreated();

    expect(CandidateFile::query()->withoutGlobalScopes()->sole()->only(['text_status', 'extracted_text']))->toBe(['text_status' => 'unreadable', 'extracted_text' => null]);
});

it('knockout answer flags but does not reject', function (): void {
    applyTo(applicationForm($this->vacancy, ['answers' => [$this->shifts->id => 'no']]))->assertCreated();

    $application = Application::query()->withoutGlobalScopes()->sole();

    expect($application->knockout_failed_at?->toIso8601String())->toBe(now()->toIso8601String())
        ->and($application->disposition)->toBe(Disposition::Active)
        ->and($application->rejection_reason_id)->toBeNull();
});

it('takes each question as RH set it: a closed one must be answered with one of its options, a text one may be left empty', function (): void {
    $years = VacancyQuestion::factory()->create(['tenant_id' => $this->tenant->id, 'vacancy_id' => $this->vacancy->id, 'text' => '¿Años de experiencia?', 'type' => QuestionType::Choice, 'options' => ['Menos de 1', '1 a 3', 'Más de 3'], 'position' => 1]);
    $about = VacancyQuestion::factory()->create(['tenant_id' => $this->tenant->id, 'vacancy_id' => $this->vacancy->id, 'text' => 'Cuéntenos de usted', 'type' => QuestionType::Text, 'position' => 2]);

    applyTo(applicationForm($this->vacancy, ['answers' => [$this->shifts->id => 'tal vez', $years->id => 'Diez']]))->assertUnprocessable()
        ->assertJsonValidationErrors(["answers.{$this->shifts->id}" => 'Elija una de las opciones.', "answers.{$years->id}" => 'Elija una de las opciones.']);
    applyTo(applicationForm($this->vacancy, ['answers' => []]))->assertUnprocessable()
        ->assertJsonValidationErrors(["answers.{$this->shifts->id}" => 'Conteste esta pregunta.', "answers.{$years->id}"]);
    applyTo(applicationForm($this->vacancy, ['answers' => [$this->shifts->id => 'yes', $years->id => '1 a 3', $about->id => str_repeat('a', 2001)]]))->assertUnprocessable()
        ->assertJsonValidationErrors(["answers.{$about->id}" => 'El campo respuesta no debe tener más de 2000 caracteres.']);

    applyTo(applicationForm($this->vacancy, ['answers' => [$this->shifts->id => 'yes', $years->id => '1 a 3', $about->id => '  ']]))->assertCreated();

    expect(Application::query()->withoutGlobalScopes()->sole()->answers)->toBe([$this->shifts->id => 'yes', $years->id => '1 a 3']);
});

it('keeps the file a question asks as an attachment of the application', function (): void {
    $license = VacancyQuestion::factory()->create(['tenant_id' => $this->tenant->id, 'vacancy_id' => $this->vacancy->id, 'text' => 'Suba su constancia DC-3', 'type' => QuestionType::File, 'position' => 1]);

    applyTo(applicationForm($this->vacancy, ['answers' => [$this->shifts->id => 'yes', $license->id => UploadedFile::fake()->createWithContent('foto.png', 'PNG')]]))
        ->assertUnprocessable()->assertJsonValidationErrors(["answers.{$license->id}" => 'El archivo debe ser un PDF o un documento de Word (.docx).']);

    applyTo(applicationForm($this->vacancy, ['answers' => [$this->shifts->id => 'yes', $license->id => cvFixture('cv.pdf', 'DC-3.pdf')]]))->assertCreated();

    $application = Application::query()->withoutGlobalScopes()->sole();
    $attachment = CandidateFile::query()->withoutGlobalScopes()->where('kind', 'attachment')->sole();

    expect($attachment->only(['application_id', 'original_name']))->toBe(['application_id' => $application->id, 'original_name' => 'DC-3.pdf'])
        ->and($application->answers)->toBe([$this->shifts->id => 'yes', $license->id => $attachment->id]);
});

it('forbidden fields are ignored and never stored', function (): void {
    applyTo(applicationForm($this->vacancy, [
        'age' => '35', 'gender' => 'hombre', 'marital_status' => 'casado', 'photo' => UploadedFile::fake()->image('foto.jpg'),
        'answers' => [$this->shifts->id => 'yes', 'age' => '35', VacancyQuestion::factory()->create(['tenant_id' => $this->tenant->id])->id => 'ajena'],
    ]))->assertCreated();

    $candidate = storedCandidate();
    $application = Application::query()->withoutGlobalScopes()->sole();

    expect(array_keys($candidate->getAttributes()))->not->toContain('age', 'gender', 'marital_status', 'photo')
        ->and($application->answers)->toBe([$this->shifts->id => 'yes'])
        ->and(CandidateFile::query()->withoutGlobalScopes()->pluck('kind')->all())->toBe(['cv'])
        ->and(Storage::disk(config()->string('filesystems.recruitment_files'))->allFiles())->toHaveCount(1)
        ->and(json_encode([$candidate->getAttributes(), $application->getAttributes()]))->not->toContain('hombre', 'casado', 'ajena');
});

it('chooses where the person saw the vacancy among the company\'s active public sources', function (): void {
    $linkedIn = Source::query()->withoutGlobalScopes()->where('tenant_id', $this->tenant->id)->whereNull('system_key')->orderBy('position')->firstOrFail();
    $internal = Source::query()->withoutGlobalScopes()->where('tenant_id', $this->tenant->id)->where('system_key', SystemSource::InternalCandidate)->sole();
    $archived = Source::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'Feria 2025', 'archived_at' => now()]);
    $foreign = Source::factory()->create(['tenant_id' => Tenant::factory()->create()->id]);

    foreach ([$internal->id, $archived->id, $foreign->id, 'no-es-uuid'] as $refused) {
        applyTo(applicationForm($this->vacancy, ['source_id' => $refused]))->assertUnprocessable()->assertJsonValidationErrors(['source_id' => 'Elija una de las opciones.']);
    }

    applyTo(applicationForm($this->vacancy, ['source_id' => $linkedIn->id]))->assertCreated();

    expect(Application::query()->withoutGlobalScopes()->sole()->source_id)->toBe($linkedIn->id)
        ->and(StageTransition::query()->withoutGlobalScopes()->sole()->source_id)->toBe($linkedIn->id);
});

it('records the notice of the AI and whether the person opposed it, only when the form showed it', function (bool $shown, ?string $opposes, ?bool $revoked): void {
    RecruitmentSetting::query()->withoutGlobalScopes()->where('tenant_id', $this->tenant->id)->update(['ai_enabled' => true]);
    $this->vacancy->update(['ai_enabled' => $shown]);

    applyTo(applicationForm($this->vacancy, $opposes === null ? [] : ['opposes_ai' => $opposes]))->assertCreated();

    $notice = CandidateConsent::query()->withoutGlobalScopes()->where('purpose', ConsentPurpose::AiAssessmentNotice)->first();

    expect($notice === null ? null : $notice->revoked_at !== null)->toBe($revoked);

    if ($notice !== null) {
        expect($notice->notice_version)->toBe(3);
    }
})->with([
    'shown, not opposed' => [true, null, false],
    'shown, opposed' => [true, '1', true],
    'not shown' => [false, '1', null],
]);

it('lets the AI assess a public applicant only when the form showed its notice and they did not oppose', function (bool $shown, ?string $opposes, bool $allowed): void {
    RecruitmentSetting::query()->withoutGlobalScopes()->where('tenant_id', $this->tenant->id)->update(['ai_enabled' => true]);
    $this->vacancy->update(['ai_enabled' => $shown]);

    applyTo(applicationForm($this->vacancy, $opposes === null ? [] : ['opposes_ai' => $opposes]))->assertCreated();

    expect(Candidate::query()->withoutGlobalScopes()->sole()->aiAllowed())->toBe($allowed);
})->with([
    'shown, not opposed' => [true, null, true],
    'shown, opposed' => [true, '1', false],
    'not shown' => [false, null, false],
]);

it('honeypot returns a fake success and stores nothing', function (): void {
    // The same answer a real application gets (the first test asserts it), so the bot learns nothing.
    applyTo(applicationForm($this->vacancy, ['website' => 'https://spam.example']))->assertCreated()->assertExactJson(['received' => true]);

    nothingWasStored();
});

it('expired or too-fast ticket fails', function (string $case): void {
    $signer = resolve(ApplicationTicket::class);
    $other = applyVacancy($this->tenant, 'operador', 'Operador');
    $form = applicationForm($this->vacancy);

    $ticket = match ($case) {
        'too fast' => $signer->issue($this->vacancy->id),
        'expired' => tap($signer->issue($this->vacancy->id), fn () => $this->travel(config()->integer('recruitment.ticket.max_seconds') + 1)->seconds()),
        'of another vacancy' => tap($signer->issue($other->id), fn () => $this->travel(30)->seconds()),
        'forged' => (now()->getTimestamp() - 30).'.'.str_repeat('a', 64),
        'missing' => '',
    };

    applyTo([...$form, 'ticket' => $ticket])->assertUnprocessable()
        ->assertJsonValidationErrors(['ticket' => 'La página se abrió hace demasiado o demasiado poco. Recargue la página e inténtelo de nuevo.']);

    expect(Candidate::query()->withoutGlobalScopes()->count())->toBe(0);
})->with(['too fast', 'expired', 'of another vacancy', 'forged', 'missing']);

it('the vacancy page carries a ticket of its own vacancy for the form, and no cache keeps the page', function (): void {
    expect($this->get('/empleos/acme/tecnico')->headers->get('Cache-Control'))->not->toContain('public')->not->toContain('s-maxage');

    $this->get('/empleos/acme/tecnico')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('form.ticket', fn (string $ticket): bool => str_starts_with($ticket, now()->getTimestamp().'.')));

    $ticket = $this->get('/empleos/acme/tecnico')->inertiaProps('form.ticket');
    $this->travel(30)->seconds();

    expect(resolve(ApplicationTicket::class)->isValid($ticket, $this->vacancy->id))->toBeTrue();
});

it('cross-site POST 403', function (): void {
    $this->withHeaders(['Sec-Fetch-Site' => 'cross-site'])->post('/empleos/acme/tecnico', applicationForm($this->vacancy), ['Accept' => 'application/json'])->assertForbidden();

    nothingWasStored();
});

it('throttle per address', function (): void {
    RateLimiter::for('careers-apply', fn (Request $request): array => [Limit::perHour(2)->by(AddressKey::for($request)), Limit::perDay(3)->by('day:'.AddressKey::for($request))]);

    applyTo(applicationForm($this->vacancy, ['email' => 'una@example.com']))->assertCreated();
    applyTo(applicationForm($this->vacancy, ['email' => 'dos@example.com']))->assertCreated();
    applyTo(applicationForm($this->vacancy, ['email' => 'tres@example.com']))->assertTooManyRequests();
    applyTo(applicationForm($this->vacancy, ['email' => 'cuatro@example.com']), address: '198.51.100.8')->assertCreated();

    expect(Candidate::query()->withoutGlobalScopes()->count())->toBe(3);
});

it('limits each address to a few applications a day, as the hourly limit resets', function (): void {
    config(['recruitment.rate_limits.applications_per_hour' => 2, 'recruitment.rate_limits.applications_per_day' => 3]);

    foreach (['una', 'dos'] as $person) {
        applyTo(applicationForm($this->vacancy, ['email' => "{$person}@example.com"]))->assertCreated();
    }

    $this->travel(2)->hours();
    applyTo(applicationForm($this->vacancy, ['email' => 'tres@example.com']))->assertCreated();
    applyTo(applicationForm($this->vacancy, ['email' => 'cuatro@example.com']))->assertTooManyRequests();
});

it('no CV, answers or name in logs', function (): void {
    $lines = [];
    Event::listen(MessageLogged::class, function (MessageLogged $event) use (&$lines): void {
        $lines[] = $event->message.' '.json_encode($event->context);
    });

    applyTo(applicationForm($this->vacancy, ['answers' => [$this->shifts->id => 'no']]))->assertCreated();

    $logged = implode("\n", $lines);
    $cvText = (string) CandidateFile::query()->withoutGlobalScopes()->sole()->extracted_text;

    expect($logged)->toContain('recruitment.application_received')
        ->not->toContain('Rogelio')
        ->not->toContain('rogelio')
        ->not->toContain('8112345678')
        ->not->toContain('"no"')
        ->not->toContain(mb_substr($cvText, 0, 40))
        ->not->toContain('CV-Rogelio');
});
