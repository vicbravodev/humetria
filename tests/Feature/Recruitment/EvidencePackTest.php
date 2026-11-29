<?php

declare(strict_types=1);

use App\Models\AuditEntry;
use App\Modules\Assistant\Support\RegulationIndex;
use App\Modules\Compensation\Models\GradeSalary;
use App\Modules\Organization\Models\JobGrade;
use App\Modules\Recruitment\Actions\EnsureRecruitmentDefaults;
use App\Modules\Recruitment\Actions\ExportEvidencePack;
use App\Modules\Recruitment\Enums\StageType;
use App\Modules\Recruitment\Enums\VacancyAudience;
use App\Modules\Recruitment\Enums\VacancyStatus;
use App\Modules\Recruitment\Models\AiAssessment;
use App\Modules\Recruitment\Models\Application;
use App\Modules\Recruitment\Models\Candidate;
use App\Modules\Recruitment\Models\Interview;
use App\Modules\Recruitment\Models\InterviewKit;
use App\Modules\Recruitment\Models\JobCriterion;
use App\Modules\Recruitment\Models\KitQuestion;
use App\Modules\Recruitment\Models\PipelineStage;
use App\Modules\Recruitment\Models\RecruitmentSetting;
use App\Modules\Recruitment\Models\Scorecard;
use App\Modules\Recruitment\Models\Vacancy;
use App\Modules\Recruitment\Support\EvidencePack;
use App\Modules\Tenancy\Contracts\CompanyModules;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;

mutates(EvidencePack::class, ExportEvidencePack::class);

// The evidence of the NMX-R-025 (design §6.10, R26): a ZIP per period of 12 months at most with the ads published in it,
// the fixed statement, the catalog of grades (with the tabulator when the company has Compensación), the interview kits and
// the procedure. Evidence for the company to review: it promises no certification, and it carries nothing of any candidate.

beforeEach(function (): void {
    // 18:00 in UTC is 12:00 in Mexico City: the last 12 months are December 2025 to November 2026.
    $this->travelTo('2026-11-27 18:00:00');
    $this->a = Tenant::factory()->create(['slug' => 'acme', 'trade_name' => 'Aceros del Norte']);
    $this->actingAs($this->owner = memberOf($this->a, TenantRole::Owner));
    workIn($this->a);
    resolve(EnsureRecruitmentDefaults::class)->handle();
    RecruitmentSetting::query()->sole()->update(['non_discrimination_statement' => 'En Aceros del Norte no discriminamos. Nunca pedimos certificado de no embarazo ni prueba de VIH.']);
    $this->vacancy = evidenceVacancy($this->a, 'Técnico electricista', '2026-03-10 18:00:00', [
        'description' => 'Mantenimiento de la línea <b>de ensamble</b>.', 'salary_min_cents' => 1_800_000, 'salary_max_cents' => 2_200_000, 'salary_unit' => 'MONTH',
        'ai_analysis' => ['analyzed_at' => '2026-03-09T18:00:00+00:00', 'findings' => [['phrase' => 'joven dinámico', 'message' => 'Pide una edad: la LFT 133 <art. 133> lo prohíbe.']]],
    ]);
});

/** A vacancy of a company published on a day, still open. */
function evidenceVacancy(Tenant $tenant, string $title, string $published, array $attributes = []): Vacancy
{
    return Vacancy::factory()->create([
        'tenant_id' => $tenant->id, 'title' => $title, 'status' => VacancyStatus::Open, 'published_at' => CarbonImmutable::parse($published, 'UTC'), ...$attributes,
    ]);
}

/** The entries of a ZIP, by name. @return array<string, string> */
function evidenceEntries(string $bytes): array
{
    $handle = tmpfile() ?: throw new RuntimeException('No temporary file.');
    fwrite($handle, $bytes);
    $zip = new ZipArchive;
    $zip->open(stream_get_meta_data($handle)['uri']);
    $entries = [];

    for ($i = 0; $i < $zip->numFiles; $i++) {
        $entries[(string) $zip->getNameIndex($i)] = (string) $zip->getFromIndex($i);
    }

    $zip->close();
    fclose($handle);

    return $entries;
}

function evidenceExport(string $period = '12m'): TestResponse
{
    return test()->get(route('tenant.recruitment.evidence', ['tenant' => 'acme', 'period' => $period]));
}

it('the pack has every section for a 12-month window', function (): void {
    $stage = PipelineStage::factory()->create(['tenant_id' => $this->a->id, 'pipeline_template_id' => null, 'vacancy_id' => $this->vacancy->id, 'name' => 'Entrevista técnica', 'type' => StageType::Interview, 'position' => 2]);
    $criterion = JobCriterion::factory()->create(['tenant_id' => $this->a->id, 'vacancy_id' => $this->vacancy->id, 'text' => 'Lee planos eléctricos']);
    $kit = InterviewKit::factory()->create(['tenant_id' => $this->a->id, 'pipeline_stage_id' => $stage->id]);
    KitQuestion::factory()->create(['tenant_id' => $this->a->id, 'interview_kit_id' => $kit->id, 'job_criterion_id' => $criterion->id, 'text' => 'Cuénteme de un plano que leyó', 'anchors' => ['No lo explica', 'Lo explica a medias', 'Lo explica', 'Lo explica y lo aplica'], 'position' => 1]);
    $grade = JobGrade::factory()->create(['tenant_id' => $this->a->id, 'category' => 'Técnico', 'level' => 'B']);
    JobGrade::factory()->create(['tenant_id' => $this->a->id, 'category' => 'Auxiliar', 'level' => 'A']);
    GradeSalary::factory()->create(['tenant_id' => $this->a->id, 'job_grade_id' => $grade->id, 'daily_salary_cents' => 65_000, 'effective_from' => '2026-01-01']);

    $response = evidenceExport()->assertOk()->assertHeader('Content-Type', 'application/zip');
    $entries = evidenceEntries($response->streamedContent());
    $ad = $entries['anuncios/2026-03-10-'.$this->vacancy->slug.'.html'] ?? '';
    $kitText = $entries['kits/'.$this->vacancy->slug.'-2.txt'] ?? '';

    expect(array_keys($entries))->toEqualCanonicalizing([
        'anuncios/2026-03-10-'.$this->vacancy->slug.'.html', 'declaracion.txt', 'puestos.csv', 'kits/'.$this->vacancy->slug.'-2.txt', 'procedimiento.md',
    ])
        ->and($response->headers->get('Content-Disposition'))->toContain('attachment')->toContain('evidencia-nmx-r-025-2025-12-01-a-2026-11-30.zip')
        // The ad with its date of publication and its text as it stands when downloaded (no copy of each version is kept):
        // its range, its text escaped, its statement; and what the analysis flagged.
        ->and($ad)->toContain('Técnico electricista')->toContain('Publicada el 10 de marzo de 2026')->toContain('Texto vigente al descargar, con su fecha de publicación.')->toContain('Postúlese en: http')->toContain("\$18,000.00\u{A0}MXN a \$22,000.00\u{A0}MXN al mes")
        ->toContain('Mantenimiento de la línea de ensamble.')->not->toContain('<b>')
        ->toContain('Nunca pedimos certificado de no embarazo ni prueba de VIH.')
        ->toContain('«joven dinámico»')->toContain('Pide una edad: la LFT 133 &lt;art. 133&gt; lo prohíbe.')->not->toContain('<art. 133>')
        ->and($entries['declaracion.txt'])->toBe("En Aceros del Norte no discriminamos. Nunca pedimos certificado de no embarazo ni prueba de VIH.\n")
        ->and($entries['puestos.csv'])->toBe("Categoría,Nivel,\"Salario diario vigente (MXN)\"\nAuxiliar,A,\nTécnico,B,650.00\n")
        ->and($kitText)->toContain('Técnico electricista')->toContain('Entrevista técnica')->toContain('1. Cuénteme de un plano que leyó')
        ->toContain('Requisito: Lee planos eléctricos')->toContain('1 · No lo explica')->toContain('4 · Lo explica y lo aplica')
        // The procedure: the stages of the company's pipeline and its settings, as evidence for review.
        ->and($entries['procedimiento.md'])->toContain('Aceros del Norte')->toContain('Del 1 de diciembre de 2025 al 30 de noviembre de 2026')
        ->toContain('1. Postulación (tipo: Postulación)')->toContain('7. Contratado (tipo: Contratación)')
        ->toContain('6 meses')->toContain('30 días')->toContain('24 horas')->toContain('20 días')->toContain('24 meses')
        ->toContain('Evidencia para su revisión');

    // Nothing promises the certification: the statement speaks of a «certificado», never of a certification.
    foreach ($entries as $name => $content) {
        expect(mb_strtolower($content))->not->toContain('certificación', "{$name} speaks of the certification")->not->toContain('garantiza');
    }
});

it('only vacancies published in the window', function (): void {
    evidenceVacancy($this->a, 'Almacenista', '2025-12-01 06:00:00');
    evidenceVacancy($this->a, 'Supervisora', '2026-11-30 23:00:00', ['status' => VacancyStatus::Closed, 'closed_at' => now(), 'audience' => VacancyAudience::Internal]);
    evidenceVacancy($this->a, 'Chofer', '2025-12-01 05:59:00');
    Vacancy::factory()->create(['tenant_id' => $this->a->id, 'title' => 'Borrador sin publicar']);
    evidenceVacancy(Tenant::factory()->create(), 'De otra empresa', '2026-06-01 18:00:00');

    $entries = evidenceEntries(evidenceExport()->assertOk()->streamedContent());
    $ads = array_values(array_filter(array_keys($entries), fn (string $name): bool => str_starts_with($name, 'anuncios/')));

    // 00:00 of December 1 in Mexico City is 06:00 in UTC; 23:59 of November 30 there is 05:59 of December 1 in UTC.
    expect($ads)->toHaveCount(3)
        ->and(implode("\n", array_map(fn (string $name): string => $entries[$name], $ads)))->toContain('Almacenista')->toContain('Supervisora')->toContain('Técnico electricista')
        ->not->toContain('Chofer')->not->toContain('Borrador sin publicar')->not->toContain('De otra empresa');

    // Another period of the page: last year has the one of the night before and the one of December 1.
    $last = evidenceEntries(evidenceExport('2025')->assertOk()->streamedContent());
    expect(array_filter(array_keys($last), fn (string $name): bool => str_starts_with($name, 'anuncios/')))->toHaveCount(2)
        ->and(implode('', $last))->toContain('Chofer')->toContain('Almacenista')->not->toContain('Técnico electricista');
});

it('an ad for the company\'s own people goes without the public link to apply', function (): void {
    $internal = evidenceVacancy($this->a, 'Supervisora de turno', '2026-06-01 18:00:00', ['audience' => VacancyAudience::Internal]);

    $ad = evidenceEntries(evidenceExport()->assertOk()->streamedContent())['anuncios/2026-06-01-'.$internal->slug.'.html'] ?? '';

    expect($ad)->toContain('Supervisora de turno')->toContain('Nunca pedimos certificado de no embarazo ni prueba de VIH.')
        ->not->toContain('Postúlese en')->not->toContain('/empleos/');
});

it('no candidate data inside', function (): void {
    $candidate = Candidate::factory()->create(['tenant_id' => $this->a->id, 'name' => 'Itzel Garza Ochoa', 'email' => 'i.garza@correo.mx', 'mobile' => '+528112345678']);
    $application = Application::factory()->create(['tenant_id' => $this->a->id, 'candidate_id' => $candidate->id, 'vacancy_id' => $this->vacancy->id]);
    $interview = Interview::factory()->create(['tenant_id' => $this->a->id, 'application_id' => $application->id, 'location' => 'Sala Monterrey']);
    Scorecard::factory()->create(['tenant_id' => $this->a->id, 'interview_id' => $interview->id, 'notes' => 'Explica con claridad sus proyectos.']);
    AiAssessment::factory()->create(['tenant_id' => $this->a->id, 'application_id' => $application->id, 'verdicts' => [['criterion_id' => 'x', 'verdict' => 'meets', 'quote' => 'Leí planos de la subestación']]]);

    $all = implode("\n", evidenceEntries(evidenceExport()->assertOk()->streamedContent()));

    expect($all)->not->toContain('Itzel')->not->toContain('i.garza@correo.mx')->not->toContain('8112345678')
        ->not->toContain('Sala Monterrey')->not->toContain('Explica con claridad')->not->toContain('subestación')
        ->not->toContain($candidate->id)->not->toContain($application->id);
});

it('audited', function (): void {
    evidenceExport('2026')->assertOk();

    $audit = AuditEntry::query()->where('event', 'recruitment.evidence_exported')->sole();

    expect($audit->actor_id)->toBe($this->owner->id)
        ->and($audit->tenant_id)->toBe($this->a->id)
        ->and($audit->metadata)->toEqual(['from' => '2026-01-01', 'to' => '2026-12-31', 'vacancies' => 1]);
});

it('lists the grades without the salary column when the company has no Compensación', function (): void {
    $grade = JobGrade::factory()->create(['tenant_id' => $this->a->id, 'category' => 'Técnico', 'level' => 'B']);
    GradeSalary::factory()->create(['tenant_id' => $this->a->id, 'job_grade_id' => $grade->id, 'daily_salary_cents' => 65_000, 'effective_from' => '2026-01-01']);
    resolve(CompanyModules::class)->syncPlan($this->a->id, ['recruitment'], CarbonImmutable::now(config()->string('app.display_timezone')));

    expect(evidenceEntries(evidenceExport()->assertOk()->streamedContent())['puestos.csv'])->toBe("Categoría,Nivel\nTécnico,B\n");
});

it('is for whoever manages vacancies, and the page offers it only to them', function (): void {
    $this->get(route('tenant.recruitment.metrics', ['tenant' => 'acme']))
        ->assertInertia(fn (Assert $page) => $page->component('recruitment/metrics')->where('canExportEvidence', true));

    $this->actingAs(memberOf($this->a, TenantRole::Viewer));
    evidenceExport()->assertForbidden();
    $this->get(route('tenant.recruitment.metrics', ['tenant' => 'acme']))
        ->assertInertia(fn (Assert $page) => $page->component('recruitment/metrics')->where('canExportEvidence', false));

    $this->actingAs(memberOf($this->a, TenantRole::Recruiter));
    evidenceExport()->assertOk();

    expect(AuditEntry::query()->where('event', 'recruitment.evidence_exported')->count())->toBe(1);
});

it('Humi search finds the NMX criterion on non-discriminatory ads', function (): void {
    $chunk = resolve(RegulationIndex::class)->search('vacantes con lenguaje incluyente', 1)[0];

    expect($chunk->norm)->toBe('NMX-R-025')
        ->and($chunk->text)->toContain('lenguaje incluyente');
});

it('Humi search finds the Reclutamiento criterion on the probation period', function (): void {
    $chunk = resolve(RegulationIndex::class)->search('periodo de prueba de dirección o especialistas', 1)[0];

    expect($chunk->norm)->toBe('Reclutamiento')
        ->and($chunk->text)->toContain('39-A');
});

it('leaves out a kit without questions and still packs the kits after it', function (): void {
    $empty = PipelineStage::factory()->create(['tenant_id' => $this->a->id, 'pipeline_template_id' => null, 'vacancy_id' => $this->vacancy->id, 'name' => 'Entrevista con RH', 'type' => StageType::Interview, 'position' => 1]);
    InterviewKit::factory()->create(['tenant_id' => $this->a->id, 'pipeline_stage_id' => $empty->id]);
    $stage = PipelineStage::factory()->create(['tenant_id' => $this->a->id, 'pipeline_template_id' => null, 'vacancy_id' => $this->vacancy->id, 'name' => 'Entrevista técnica', 'type' => StageType::Interview, 'position' => 2]);
    $criterion = JobCriterion::factory()->create(['tenant_id' => $this->a->id, 'vacancy_id' => $this->vacancy->id, 'text' => 'Lee planos eléctricos']);
    $kit = InterviewKit::factory()->create(['tenant_id' => $this->a->id, 'pipeline_stage_id' => $stage->id]);
    KitQuestion::factory()->create(['tenant_id' => $this->a->id, 'interview_kit_id' => $kit->id, 'job_criterion_id' => $criterion->id, 'text' => 'Cuénteme de un plano que leyó', 'position' => 1]);

    $kits = array_values(array_filter(array_keys(evidenceEntries(evidenceExport()->assertOk()->streamedContent())), fn (string $name): bool => str_starts_with($name, 'kits/')));

    expect($kits)->toBe(['kits/'.$this->vacancy->slug.'-2.txt']);
});
