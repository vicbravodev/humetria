<?php

declare(strict_types=1);

use App\Models\AuditEntry;
use App\Modules\Organization\Models\Employee;
use App\Modules\Recruitment\Actions\EnsureRecruitmentDefaults;
use App\Modules\Recruitment\Actions\MergeCandidates;
use App\Modules\Recruitment\Enums\ConsentPurpose;
use App\Modules\Recruitment\Enums\StageType;
use App\Modules\Recruitment\Models\Application;
use App\Modules\Recruitment\Models\Candidate;
use App\Modules\Recruitment\Models\CandidateAccessToken;
use App\Modules\Recruitment\Models\CandidateConsent;
use App\Modules\Recruitment\Models\CandidateFile;
use App\Modules\Recruitment\Models\DataRequest;
use App\Modules\Recruitment\Models\PipelineStage;
use App\Modules\Recruitment\Models\StageTransition;
use App\Modules\Recruitment\Models\Vacancy;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

mutates(MergeCandidates::class);

// «Unir las dos candidaturas» (ruling R23): a person of the company who applied once from outside with a personal email and
// again from their portal is two candidates. RH joins the one from outside into the employee's, which keeps everything.

beforeEach(function (): void {
    CarbonImmutable::setTestNow('2026-11-27 18:00:00');
    Notification::fake();
    $this->a = Tenant::factory()->create(['slug' => 'acme']);
    $this->actingAs($this->owner = memberOf($this->a, TenantRole::Owner));
    workIn($this->a);
    resolve(EnsureRecruitmentDefaults::class)->handle();
    $this->pedro = Employee::factory()->create(['tenant_id' => $this->a->id, 'name' => 'Pedro Salinas Ortiz', 'email' => null]);
    $this->target = Candidate::factory()->create(['tenant_id' => $this->a->id, 'name' => 'Pedro Salinas Ortiz', 'email' => null, 'employee_id' => $this->pedro->id, 'retention_starts_at' => now()->subMonth()]);
    $this->source = Candidate::factory()->create(['tenant_id' => $this->a->id, 'name' => 'Pedro S.', 'email' => 'pedro.personal@example.com', 'mobile' => '+528112345678', 'retention_starts_at' => now()->subDay()]);
});

function mergeVacancy(Tenant $tenant, string $title): Vacancy
{
    $vacancy = Vacancy::factory()->open()->create(['tenant_id' => $tenant->id, 'title' => $title]);
    PipelineStage::factory()->create(['tenant_id' => $tenant->id, 'vacancy_id' => $vacancy->id, 'pipeline_template_id' => null, 'name' => 'Postulados', 'type' => StageType::Applied, 'position' => 0]);

    return $vacancy;
}

function mergeApplication(Candidate $candidate, Vacancy $vacancy): Application
{
    $application = Application::factory()->create([
        'tenant_id' => $candidate->tenant_id, 'candidate_id' => $candidate->id, 'vacancy_id' => $vacancy->id, 'employee_id' => $candidate->employee_id,
        'pipeline_stage_id' => PipelineStage::query()->where('vacancy_id', $vacancy->id)->valueOrFail('id'),
    ]);
    StageTransition::factory()->create(['tenant_id' => $candidate->tenant_id, 'vacancy_id' => $vacancy->id, 'application_id' => $application->id, 'from_type' => null, 'to_type' => StageType::Applied, 'source_id' => $application->source_id, 'actor_key' => 'candidate', 'occurred_at' => now()->subDays(3)]);

    return $application;
}

function mergeInto(object $test): Illuminate\Testing\TestResponse
{
    return $test->post(route('tenant.recruitment.candidates.merge', [$test->a, $test->source->id]), ['into' => $test->target->id]);
}

it('moves the applications, files, consents and data requests to the employee\'s candidate and deletes the other', function (): void {
    $theirs = mergeApplication($this->target, mergeVacancy($this->a, 'Supervisor de turno nocturno'));
    $public = mergeApplication($this->source, mergeVacancy($this->a, 'Analista de nómina'));
    $file = CandidateFile::factory()->create(['tenant_id' => $this->a->id, 'candidate_id' => $this->source->id, 'application_id' => $public->id]);
    $consent = CandidateConsent::factory()->create(['tenant_id' => $this->a->id, 'candidate_id' => $this->source->id, 'purpose' => ConsentPurpose::Process, 'notice_version' => 1]);
    $request = DataRequest::factory()->create(['tenant_id' => $this->a->id, 'candidate_id' => $this->source->id]);
    CandidateAccessToken::factory()->create(['tenant_id' => $this->a->id, 'candidate_id' => $this->source->id]);
    $lines = new ArrayObject;
    Log::listen(fn (MessageLogged $logged) => $lines[] = [$logged->message, $logged->context]);

    mergeInto($this)->assertSessionHasNoErrors()->assertRedirect(route('tenant.recruitment.candidates.show', [$this->a, $this->target->id]))
        ->assertInertiaFlash('toast.message', 'Se unieron las dos candidaturas.');
    workIn($this->a);

    expect(Candidate::query()->find($this->source->id))->toBeNull()
        ->and(Application::query()->where('candidate_id', $this->target->id)->pluck('id')->sort()->values()->all())->toBe(collect([$theirs->id, $public->id])->sort()->values()->all())
        ->and($public->refresh()->employee_id)->toBe($this->pedro->id)
        ->and($file->refresh()->candidate_id)->toBe($this->target->id)
        ->and($consent->refresh()->candidate_id)->toBe($this->target->id)
        ->and($request->refresh()->candidate_id)->toBe($this->target->id)
        ->and(CandidateAccessToken::query()->count())->toBe(0)
        // The employee's keeps its name; what it lacked comes from the other.
        ->and($this->target->refresh()->only(['name', 'email', 'mobile', 'employee_id']))->toBe(['name' => 'Pedro Salinas Ortiz', 'email' => 'pedro.personal@example.com', 'mobile' => '+528112345678', 'employee_id' => $this->pedro->id])
        ->and($this->target->retention_starts_at?->toIso8601String())->toBe(now()->subDay()->toIso8601String())
        ->and(AuditEntry::query()->where('event', 'recruitment.candidates_merged')->sole()->only(['subject_id', 'metadata']))
        ->toEqual(['subject_id' => $this->target->id, 'metadata' => ['merged_candidate_id' => $this->source->id, 'applications' => 1]])
        ->and(array_values(array_filter($lines->getArrayCopy(), fn (array $line): bool => $line[0] === 'recruitment.candidates_merged')))
        ->toBe([['recruitment.candidates_merged', ['candidate_id' => $this->target->id, 'merged_candidate_id' => $this->source->id, 'applications' => 1, 'by' => $this->owner->id]]]);
});

it('keeps the history of every moved application', function (): void {
    $public = mergeApplication($this->source, mergeVacancy($this->a, 'Analista de nómina'));
    $before = StageTransition::query()->where('application_id', $public->id)->get(['id', 'event', 'to_type', 'occurred_at'])->toArray();

    mergeInto($this)->assertSessionHasNoErrors();
    workIn($this->a);

    expect(StageTransition::query()->where('application_id', $public->id)->get(['id', 'event', 'to_type', 'occurred_at'])->toArray())->toBe($before)->not->toBe([]);
    $this->get(route('tenant.recruitment.candidates.show', [$this->a, $this->target->id, 'application' => $public->id]))->assertOk()
        ->assertInertia(fn ($page) => $page->where('focus.id', $public->id)->has('history', 1));
});

it('refuses when both applied to the same vacancy, naming it, and changes nothing', function (): void {
    $vacancy = mergeVacancy($this->a, 'Supervisor de turno nocturno');
    mergeApplication($this->target, $vacancy);
    $public = mergeApplication($this->source, $vacancy);
    $consent = CandidateConsent::factory()->create(['tenant_id' => $this->a->id, 'candidate_id' => $this->source->id, 'purpose' => ConsentPurpose::Process, 'notice_version' => 1]);

    mergeInto($this)->assertSessionHasErrors(['into' => 'Las dos candidaturas se postularon a «Supervisor de turno nocturno»: no se pueden unir.']);
    workIn($this->a);

    expect(Candidate::query()->find($this->source->id))->not->toBeNull()
        ->and($public->refresh()->candidate_id)->toBe($this->source->id)
        ->and($consent->refresh()->candidate_id)->toBe($this->source->id)
        ->and(AuditEntry::query()->where('event', 'recruitment.candidates_merged')->exists())->toBeFalse();
});

it('refuses when both have an open request of their data of one kind, and changes nothing', function (): void {
    $theirs = DataRequest::factory()->create(['tenant_id' => $this->a->id, 'candidate_id' => $this->target->id]);
    $other = DataRequest::factory()->create(['tenant_id' => $this->a->id, 'candidate_id' => $this->source->id]);
    $public = mergeApplication($this->source, mergeVacancy($this->a, 'Analista de nómina'));

    mergeInto($this)->assertSessionHasErrors(['into' => 'Las dos candidaturas tienen abierta una solicitud de datos del mismo tipo: respóndela antes de unirlas.']);
    workIn($this->a);

    expect(Candidate::query()->find($this->source->id))->not->toBeNull()
        ->and($other->refresh()->candidate_id)->toBe($this->source->id)
        ->and($theirs->refresh()->candidate_id)->toBe($this->target->id)
        ->and($public->refresh()->candidate_id)->toBe($this->source->id)
        ->and(AuditEntry::query()->where('event', 'recruitment.candidates_merged')->exists())->toBeFalse();
});

it('joining a candidate already joined does nothing more: one audit entry, and the page of the employee\'s', function (): void {
    $stale = Candidate::query()->findOrFail($this->source->id);

    mergeInto($this)->assertSessionHasNoErrors();
    mergeInto($this)->assertSessionHasNoErrors()->assertRedirect(route('tenant.recruitment.candidates.show', [$this->a, $this->target->id]));
    workIn($this->a);
    // Two at once: the second read the source before the first deleted it.
    resolve(MergeCandidates::class)->handle($stale, $this->target, $this->owner->id);

    expect(AuditEntry::query()->where('event', 'recruitment.candidates_merged')->count())->toBe(1);
});

it('joins only into the candidate of an employee, and never one of another employee', function (): void {
    $stranger = Candidate::factory()->create(['tenant_id' => $this->a->id]);
    $other = Candidate::factory()->create(['tenant_id' => $this->a->id, 'employee_id' => Employee::factory()->create(['tenant_id' => $this->a->id])->id]);
    $merge = resolve(MergeCandidates::class);

    expect(fn () => $merge->handle($this->source, $stranger, $this->owner->id))->toThrow(ValidationException::class)
        ->and(fn () => $merge->handle($other, $this->target, $this->owner->id))->toThrow(ValidationException::class)
        ->and(fn () => $merge->handle($this->target, $this->target, $this->owner->id))->toThrow(ValidationException::class)
        ->and(Candidate::query()->count())->toBe(4);
});

it('the employee\'s may AI-assess per the latest notice of the AI of both', function (): void {
    CandidateConsent::factory()->create(['tenant_id' => $this->a->id, 'candidate_id' => $this->target->id, 'purpose' => ConsentPurpose::AiAssessmentNotice, 'notice_version' => 1, 'given_at' => now()->subDays(5)]);
    // Later, from outside, the person opposed.
    CandidateConsent::factory()->create(['tenant_id' => $this->a->id, 'candidate_id' => $this->source->id, 'purpose' => ConsentPurpose::AiAssessmentNotice, 'notice_version' => 1, 'given_at' => now()->subDay(), 'revoked_at' => now()->subDay()]);
    expect($this->target->aiAllowed())->toBeTrue();

    mergeInto($this)->assertSessionHasNoErrors();
    workIn($this->a);

    expect($this->target->refresh()->aiAllowed())->toBeFalse()
        ->and($this->target->opposesAi())->toBeTrue();
});

// Residual of the final review: a blocked candidate (retention) is out of every list and waits to be erased; a merge never
// brings them back, whatever `into` the request names.
it('refuses to join into a blocked candidate, on into, and changes nothing', function (): void {
    $this->target->update(['blocked_at' => now()->subWeek()]);
    $public = mergeApplication($this->source, mergeVacancy($this->a, 'Analista de nómina'));

    mergeInto($this)->assertSessionHasErrors(['into' => 'Esa candidatura está bloqueada por la retención: no se puede unir.']);

    expect($this->target->refresh()->blocked_at)->not->toBeNull()
        ->and(Candidate::query()->whereKey($this->source->id)->exists())->toBeTrue()
        ->and($public->refresh()->candidate_id)->toBe($this->source->id);
});

it('only whoever manages the privacy of candidates joins them; another company gets a 404', function (): void {
    foreach ([TenantRole::Recruiter, TenantRole::Viewer] as $role) {
        $this->actingAs(memberOf($this->a, $role));
        mergeInto($this)->assertForbidden();
    }

    $b = Tenant::factory()->create();
    $this->actingAs(memberOf($b, TenantRole::Owner));
    $this->post(route('tenant.recruitment.candidates.merge', [$b, $this->source->id]), ['into' => $this->target->id])->assertNotFound();
    workIn($this->a);
    expect(Candidate::query()->count())->toBe(2);
});

it('the page of a candidate says whether the viewer may join two candidates', function (): void {
    $page = fn () => $this->get(route('tenant.recruitment.candidates.show', [$this->a, $this->source->id]));

    $page()->assertInertia(fn ($page) => $page->where('canMerge', true));
    $this->actingAs(memberOf($this->a, TenantRole::Recruiter));
    $page()->assertInertia(fn ($page) => $page->where('canMerge', false));
});

it('a link to download the data survives the merge and exports the person they became', function (): void {
    $request = DataRequest::factory()->create(['tenant_id' => $this->a->id, 'candidate_id' => $this->source->id, 'status' => 'answered', 'answered_at' => now()]);
    $url = resolve(App\Modules\Recruitment\Support\DataDownloadLinks::class)->issue($request);

    mergeInto($this)->assertSessionHasNoErrors();

    $download = $this->post((string) parse_url($url, PHP_URL_PATH), [], ['Sec-Fetch-Site' => 'same-origin'])->assertOk();
    $zip = new ZipArchive;
    $path = (string) tempnam(sys_get_temp_dir(), 'merged');
    file_put_contents($path, $download->streamedContent());
    $zip->open($path);
    $data = json_decode((string) $zip->getFromName('datos.json'), true, flags: JSON_THROW_ON_ERROR);
    $zip->close();
    unlink($path);

    expect($data['contacto']['nombre'])->toBe('Pedro Salinas Ortiz')
        ->and(AuditEntry::query()->where('event', 'recruitment.candidate_exported')->sole()->subject_id)->toBe($this->target->id);
});

// I2: a public application with a known email is a new candidate flagged as a possible duplicate; RH sees it on its page and
// joins it into the candidate who has that email, with this same «Unir las dos candidaturas».
it('RH sees a possible duplicate on its page and merges it into the candidate with its email, whose opposition to the AI stays', function (): void {
    $known = Candidate::factory()->create(['tenant_id' => $this->a->id, 'name' => 'Rosa Elena Garza', 'email' => 'rosa@example.com']);
    CandidateConsent::factory()->create(['tenant_id' => $this->a->id, 'candidate_id' => $known->id, 'purpose' => ConsentPurpose::AiAssessmentNotice, 'given_at' => now()->subWeek(), 'revoked_at' => now()->subWeek()]);
    $duplicate = Candidate::factory()->create(['tenant_id' => $this->a->id, 'name' => 'Rosa G.', 'email' => 'rosa@example.com', 'possible_duplicate' => true]);
    CandidateConsent::factory()->create(['tenant_id' => $this->a->id, 'candidate_id' => $duplicate->id, 'purpose' => ConsentPurpose::AiAssessmentNotice, 'given_at' => now(), 'revoked_at' => null]);
    $application = mergeApplication($duplicate, mergeVacancy($this->a, 'Montacarguista'));

    $this->get(route('tenant.recruitment.candidates.show', [$this->a, $duplicate->id]))->assertInertia(fn (Inertia\Testing\AssertableInertia $page) => $page
        ->where('duplicateOf', ['id' => $known->id, 'name' => 'Rosa Elena Garza']));
    $this->get(route('tenant.recruitment.candidates.show', [$this->a, $known->id]))->assertInertia(fn (Inertia\Testing\AssertableInertia $page) => $page->where('duplicateOf', null));

    $this->post(route('tenant.recruitment.candidates.merge', [$this->a, $duplicate->id]), ['into' => $known->id])
        ->assertSessionHasNoErrors()->assertRedirect(route('tenant.recruitment.candidates.show', [$this->a, $known->id]));

    expect(Candidate::query()->whereKey($duplicate->id)->exists())->toBeFalse()
        ->and($application->refresh()->candidate_id)->toBe($known->id)
        ->and($known->refresh()->name)->toBe('Rosa Elena Garza')
        ->and($known->opposesAi())->toBeTrue();
});

it('a possible duplicate joins only the candidate who has its email', function (): void {
    $duplicate = Candidate::factory()->create(['tenant_id' => $this->a->id, 'email' => 'rosa@example.com', 'possible_duplicate' => true]);
    $stranger = Candidate::factory()->create(['tenant_id' => $this->a->id, 'email' => 'otra@example.com']);

    $this->post(route('tenant.recruitment.candidates.merge', [$this->a, $duplicate->id]), ['into' => $stranger->id])->assertSessionHasErrors('into');

    expect(Candidate::query()->whereKey($duplicate->id)->exists())->toBeTrue();
});
