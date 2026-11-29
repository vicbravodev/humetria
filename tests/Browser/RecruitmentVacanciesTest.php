<?php

declare(strict_types=1);

use App\Modules\Recruitment\Enums\CriterionKind;
use App\Modules\Recruitment\Enums\StageType;
use App\Modules\Recruitment\Enums\WorkMode;
use App\Modules\Recruitment\Models\Vacancy;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;
use Database\Factories\Recruitment\ApplicationFactory;
use Database\Factories\Recruitment\JobCriterionFactory;
use Database\Factories\Recruitment\PipelineStageFactory;
use Database\Factories\Recruitment\VacancyFactory;
use Database\Factories\Recruitment\VacancyOpeningFactory;

// Light and dark, on a desktop and on a phone.
$looks = [
    'light' => [false, false],
    'dark' => [true, false],
    'light, phone' => [false, true],
    'dark, phone' => [true, true],
];

/** The company has one open vacancy with two openings, its criteria and three applications waiting; returns it. */
function openVacancyForBrowser(): Vacancy
{
    signInToPanel();
    $tenant = Tenant::query()->where('slug', 'acme')->firstOrFail();
    workIn($tenant);
    $center = WorkCenter::factory()->create(['tenant_id' => $tenant->id, 'name' => 'CEDIS Escobedo']);
    $vacancy = VacancyFactory::new()->open()->createOne([
        'tenant_id' => $tenant->id, 'title' => 'Técnico de mantenimiento eléctrico', 'slug' => 'tecnico-de-mantenimiento-electrico',
        'work_center_id' => $center->id, 'work_mode' => WorkMode::Onsite,
        'salary_min_cents' => 1_800_000, 'salary_max_cents' => 2_200_000, 'salary_unit' => 'MONTH',
        'daily_tasks' => ['Revisar tableros eléctricos'], 'benefits' => ['Vales de despensa'],
    ]);
    VacancyOpeningFactory::new()->count(2)->create(['tenant_id' => $tenant->id, 'vacancy_id' => $vacancy->id]);
    JobCriterionFactory::new()->create(['tenant_id' => $tenant->id, 'vacancy_id' => $vacancy->id, 'text' => 'Constancia DC-3 vigente', 'kind' => CriterionKind::Required]);
    $applied = PipelineStageFactory::new()->createOne(['tenant_id' => $tenant->id, 'vacancy_id' => $vacancy->id, 'pipeline_template_id' => null, 'name' => 'Postulación', 'type' => StageType::Applied, 'position' => 0]);
    PipelineStageFactory::new()->createOne(['tenant_id' => $tenant->id, 'vacancy_id' => $vacancy->id, 'pipeline_template_id' => null, 'name' => 'Contratado', 'type' => StageType::Hired, 'position' => 1]);
    ApplicationFactory::new()->count(3)->create(['tenant_id' => $tenant->id, 'vacancy_id' => $vacancy->id, 'pipeline_stage_id' => $applied->id]);

    return $vacancy;
}

it('lists the vacancies with their openings and their applications by stage', function (bool $dark, bool $mobile): void {
    openVacancyForBrowser();

    visitPage('recruitment/vacancies', '/admin/acme/recruitment/vacancies', $dark, $mobile)
        ->assertSee('Técnico de mantenimiento eléctrico')
        ->assertSee('1 abierta con 2 plazas por cubrir.')
        ->assertSee('0 de 2 plazas cubiertas')
        ->assertSee('3 por revisar')
        ->assertSee('Postulados')
        ->assertNoJavaScriptErrors()
        ->assertScript(cspViolations(), '[]');
})->with($looks);

it('says what to do when there are no vacancies yet', function (): void {
    signInToPanel();

    visitPage('recruitment/vacancies', '/admin/acme/recruitment/vacancies')
        ->assertSee('Aún no tienes vacantes abiertas')
        ->assertSee('Crear vacante')
        ->assertNoJavaScriptErrors();
});

it('edits a vacancy by sections', function (bool $dark, bool $mobile): void {
    $vacancy = openVacancyForBrowser();

    visitPage('recruitment/vacancy-edit', "/admin/acme/recruitment/vacancies/{$vacancy->id}/edit", $dark, $mobile)
        ->assertSee('Puesto')
        ->assertSee('Salario')
        ->assertSee('Perfil y criterios')
        ->assertSee('Constancia DC-3 vigente')
        ->assertSee('Preguntas al postularse')
        ->assertSee('Equipo')
        ->assertSee('Publicación')
        ->assertSee('Nunca pedimos certificado de no embarazo ni prueba de VIH')
        ->assertValue('#salary_min', '18000')
        ->assertNoJavaScriptErrors()
        ->assertScript(cspViolations(), '[]');
})->with($looks);

it('adds a knockout question and saves it with the vacancy', function (): void {
    $vacancy = openVacancyForBrowser();

    visitPage('recruitment/vacancy-edit', "/admin/acme/recruitment/vacancies/{$vacancy->id}/edit")
        ->press('Agregar pregunta')
        ->fill('#question-text', '¿Cuenta con constancia DC-3 vigente?')
        ->click('#question-knockout')
        ->click('#pass-yes')
        ->press('Guardar pregunta')
        ->assertSee('Eliminatoria si responde «No»')
        ->press('Guardar cambios')
        ->assertSee('Cambios guardados.')
        ->assertNoJavaScriptErrors();

    expect(App\Modules\Recruitment\Models\VacancyQuestion::query()->where('vacancy_id', $vacancy->id)->sole()->knockout_answer)->toBe(['yes']);
});

it('creates a draft from the empty editor', function (): void {
    signInToPanel();

    visitPage('recruitment/vacancy-edit', '/admin/acme/recruitment/vacancies/create')
        ->fill('#title', 'Operador de montacargas')
        ->press('Guardar borrador')
        ->assertSee('Borrador guardado.')
        ->assertValue('#title', 'Operador de montacargas')
        ->assertNoJavaScriptErrors();
});

it('offers the tabulator of the chosen grade and fills the range only when asked', function (): void {
    signInToPanel();
    $tenant = Tenant::query()->where('slug', 'acme')->firstOrFail();
    $grade = App\Modules\Organization\Models\JobGrade::factory()->create(['tenant_id' => $tenant->id, 'category' => 'Técnico', 'level' => 'B']);
    App\Modules\Compensation\Models\GradeSalary::factory()->create(['tenant_id' => $tenant->id, 'job_grade_id' => $grade->id, 'daily_salary_cents' => 65_000, 'effective_from' => '2026-01-01']);

    visitPage('recruitment/vacancy-edit', '/admin/acme/recruitment/vacancies/create')
        ->click('#job_grade_id')
        ->click('Técnico · B')
        ->assertSee('El tabulador de Compensación da')
        ->assertValue('#salary_min', '')
        ->assertSee("Usar el tabulador: \$650.00\u{A0}MXN al día")
        ->click('button:has-text("Usar el tabulador")')
        ->assertValue('#salary_min', '650')
        ->assertValue('#salary_max', '650')
        ->assertSee('al día')
        ->assertNoJavaScriptErrors();
});

it('writes the kit of an interview stage, each question with its criterion and the anchors it starts with', function (bool $dark, bool $mobile): void {
    $vacancy = openVacancyForBrowser();
    PipelineStageFactory::new()->createOne(['tenant_id' => $vacancy->tenant_id, 'vacancy_id' => $vacancy->id, 'pipeline_template_id' => null, 'name' => 'Entrevista con el área', 'type' => StageType::Interview, 'position' => 5]);

    visitPage('recruitment/vacancy-edit', "/admin/acme/recruitment/vacancies/{$vacancy->id}/edit", $dark, $mobile)
        ->assertSee('Kits de entrevista')
        ->assertSee('Sin preguntas')
        ->press('Armar kit')
        ->press('Agregar pregunta al kit')
        ->click('#kit-question-0-criterion')
        ->click('[role="option"]:has-text("Constancia DC-3 vigente")')
        ->fill('#kit-question-0-text', '¿Qué pasos sigue antes de abrir un tablero energizado?')
        ->assertValue('[name="questions[0][anchors][3]"]', 'Lo enseña a otros')
        ->press('Guardar kit')
        ->assertSee('Kit de entrevista guardado.')
        ->assertSee('1 pregunta')
        ->assertNoJavaScriptErrors()
        ->assertScript(cspViolations(), '[]');

    expect(App\Modules\Recruitment\Models\KitQuestion::query()->sole()->anchors)->toBe(['No lo demuestra', 'Lo hace con ayuda', 'Lo hace solo', 'Lo enseña a otros']);
})->with(['light' => [false, false], 'dark, phone' => [true, true]]);

it('shows a kit fixed by a scorecard already sent as read-only, saying why', function (): void {
    $vacancy = openVacancyForBrowser();
    $stage = PipelineStageFactory::new()->createOne(['tenant_id' => $vacancy->tenant_id, 'vacancy_id' => $vacancy->id, 'pipeline_template_id' => null, 'name' => 'Entrevista con el área', 'type' => StageType::Interview, 'position' => 5]);
    $kit = Database\Factories\Recruitment\InterviewKitFactory::new()->createOne(['tenant_id' => $vacancy->tenant_id, 'pipeline_stage_id' => $stage->id]);
    Database\Factories\Recruitment\KitQuestionFactory::new()->createOne(['tenant_id' => $vacancy->tenant_id, 'interview_kit_id' => $kit->id, 'job_criterion_id' => App\Modules\Recruitment\Models\JobCriterion::query()->where('vacancy_id', $vacancy->id)->valueOrFail('id'), 'text' => '¿Qué pasos sigue antes de abrir un tablero energizado?']);
    $interview = Database\Factories\Recruitment\InterviewFactory::new()->createOne(['tenant_id' => $vacancy->tenant_id, 'application_id' => App\Modules\Recruitment\Models\Application::query()->where('vacancy_id', $vacancy->id)->valueOrFail('id'), 'pipeline_stage_id' => $stage->id]);
    Database\Factories\Recruitment\ScorecardFactory::new()->createOne(['tenant_id' => $vacancy->tenant_id, 'interview_id' => $interview->id]);

    visitPage('recruitment/vacancy-edit', "/admin/acme/recruitment/vacancies/{$vacancy->id}/edit", true, true)
        ->assertSee('1 pregunta · fijo: ya tiene evaluaciones')
        ->press('Ver kit')
        ->assertSee('Este kit ya tiene evaluaciones enviadas y no se puede cambiar')
        ->assertSee('Constancia DC-3 vigente')
        ->assertSee('3 · Ejemplo claro')
        ->assertDontSee('Guardar kit')
        ->assertNoJavaScriptErrors()
        ->assertScript(cspViolations(), '[]');
});

it('shows what the analysis found and warns before publishing a phrase still in the vacancy', function (bool $dark, bool $mobile): void {
    $vacancy = openVacancyForBrowser();
    $vacancy->update([
        'status' => App\Modules\Recruitment\Enums\VacancyStatus::Paused, 'ai_enabled' => true, 'description' => 'Buscamos hombre de 25 a 35 años.',
        'ai_analysis' => ['analyzed_at' => '2026-11-26T16:42:00+00:00', 'findings' => [
            ['phrase' => 'Buscamos hombre de 25 a 35 años', 'message' => 'Discrimina por sexo y edad (LFT, art. 133, fr. I).'],
            ['phrase' => null, 'message' => 'Ninguna pregunta del kit evalúa «Constancia DC-3 vigente».'],
        ]],
    ]);

    visitPage('recruitment/vacancy-edit', "/admin/acme/recruitment/vacancies/{$vacancy->id}/edit", $dark, $mobile)
        ->assertSee('Analizar vacante')
        ->assertSee('Lo que encontró el análisis')
        ->assertSee('«Buscamos hombre de 25 a 35 años»')
        ->assertSee('Ninguna pregunta del kit evalúa')
        ->assertSee('Revisa el lenguaje antes de publicar.')
        ->assertSee('Redactar anuncio con IA')
        ->assertNoJavaScriptErrors()
        ->assertScript(cspViolations(), '[]');
})->with($looks);

it('puts a draft of the AI in the description only when HR uses it', function (): void {
    $vacancy = openVacancyForBrowser();
    $vacancy->update(['ai_enabled' => true, 'description' => 'Texto anterior.']);
    App\Modules\Recruitment\Agents\AdWriter::fake(fn (): array => ['ad' => 'Únase al equipo de mantenimiento del CEDIS.']);

    visitPage('recruitment/vacancy-edit', "/admin/acme/recruitment/vacancies/{$vacancy->id}/edit")
        ->press('Redactar anuncio con IA')
        ->assertSee('Únase al equipo de mantenimiento del CEDIS.')
        ->assertValue('#description', 'Texto anterior.')
        ->press('Usar como descripción')
        ->assertValue('#description', 'Únase al equipo de mantenimiento del CEDIS.')
        ->assertNoJavaScriptErrors();

    expect($vacancy->refresh()->description)->toBe('Texto anterior.');
});

it('adds the questions the AI proposes to the kit being edited, and saves nothing until «Guardar kit»', function (): void {
    $vacancy = openVacancyForBrowser();
    $vacancy->update(['ai_enabled' => true]);
    PipelineStageFactory::new()->createOne(['tenant_id' => $vacancy->tenant_id, 'vacancy_id' => $vacancy->id, 'pipeline_template_id' => null, 'name' => 'Entrevista con el área', 'type' => StageType::Interview, 'position' => 5]);
    App\Modules\Recruitment\Agents\QuestionProposer::fake(fn (): array => ['questions' => [
        ['criterion' => 1, 'text' => '¿Qué trabajos hizo con su constancia DC-3?', 'anchors' => ['No la tiene', 'Vencida', 'Vigente', 'Vigente y la aplica']],
    ]]);

    visitPage('recruitment/vacancy-edit', "/admin/acme/recruitment/vacancies/{$vacancy->id}/edit")
        ->press('Armar kit')
        ->press('Proponer preguntas con IA')
        ->assertValue('#kit-question-0-text', '¿Qué trabajos hizo con su constancia DC-3?')
        ->assertValue('[name="questions[0][anchors][3]"]', 'Vigente y la aplica')
        ->assertSee('Guardar kit')
        ->assertNoJavaScriptErrors();

    expect(App\Modules\Recruitment\Models\KitQuestion::query()->count())->toBe(0);
});

it('acts on each finding in the form only: removes the phrase, rewrites a criterion, removes another, and RH saves', function (): void {
    $vacancy = openVacancyForBrowser();
    $vague = JobCriterionFactory::new()->create(['tenant_id' => $vacancy->tenant_id, 'vacancy_id' => $vacancy->id, 'text' => 'Excelente presentación', 'kind' => CriterionKind::Preferred, 'position' => 1]);
    $unscored = JobCriterionFactory::new()->create(['tenant_id' => $vacancy->tenant_id, 'vacancy_id' => $vacancy->id, 'text' => 'Manejo de PLC Allen-Bradley', 'kind' => CriterionKind::Preferred, 'position' => 2]);
    $vacancy->update([
        'ai_enabled' => true, 'description' => 'Buscamos hombre de 25 a 35 años para dar mantenimiento a montacargas.',
        'ai_analysis' => ['analyzed_at' => '2026-11-26T16:42:00+00:00', 'findings' => [
            ['phrase' => 'Buscamos hombre de 25 a 35 años', 'message' => 'Discrimina por sexo y edad.', 'criterion_id' => null, 'suggestion' => null],
            ['phrase' => null, 'message' => 'Es un criterio vago.', 'criterion_id' => $vague->id, 'suggestion' => 'Sigue el protocolo de seguridad y el uniforme de planta'],
            ['phrase' => null, 'message' => 'Ninguna pregunta del kit lo evalúa.', 'criterion_id' => $unscored->id, 'suggestion' => null],
        ]],
    ]);

    $page = visitPage('recruitment/vacancy-edit', "/admin/acme/recruitment/vacancies/{$vacancy->id}/edit");
    $page->press('Quitar la frase')
        ->assertValue('#description', 'para dar mantenimiento a montacargas.')
        ->press('Reescribir criterio')
        ->assertSee('Sigue el protocolo de seguridad y el uniforme de planta')
        ->press('Quitar criterio')
        ->assertDontSee('Manejo de PLC Allen-Bradley')
        ->assertSee('Hiciste los cambios en el formulario: guárdalos para que cuenten.')
        ->assertNoJavaScriptErrors();

    expect($vacancy->refresh()->description)->toStartWith('Buscamos hombre')
        ->and(App\Modules\Recruitment\Models\JobCriterion::query()->where('vacancy_id', $vacancy->id)->count())->toBe(3);

    $page->press('Guardar cambios')->assertSee('Cambios guardados.')
        ->assertDontSee('Hiciste los cambios en el formulario');

    expect($vacancy->refresh()->description)->toBe('para dar mantenimiento a montacargas.')
        ->and(App\Modules\Recruitment\Models\JobCriterion::query()->where('vacancy_id', $vacancy->id)->orderBy('position')->pluck('text')->all())
        ->toBe(['Constancia DC-3 vigente', 'Sigue el protocolo de seguridad y el uniforme de planta']);
});

it('keeps saving in sight while the editor scrolls, with an index of its sections on a wide screen', function (int $width): void {
    $vacancy = openVacancyForBrowser();
    $page = resizeTo(visitPage('recruitment/vacancy-edit', "/admin/acme/recruitment/vacancies/{$vacancy->id}/edit"), $width);
    // Where «Guardar cambios» sits on screen after scrolling to the first section.
    $inSight = '() => new Promise((resolve) => { document.querySelector("#vacancy-salary").scrollIntoView(); requestAnimationFrame(() => requestAnimationFrame(() => { const box = [...document.querySelectorAll("button")].find((button) => button.textContent.trim() === "Guardar cambios").getBoundingClientRect(); resolve(box.top >= 0 && box.bottom <= innerHeight); })); })';

    $page->assertScript($inSight, true)
        ->assertNoJavaScriptErrors();

    if ($width >= 1280) {
        $page->assertSeeIn('nav[aria-label="Secciones de la vacante"]', 'Salario')
            ->assertSeeIn('nav[aria-label="Secciones de la vacante"]', 'Publicación')
            ->assertSeeIn('nav[aria-label="Secciones de la vacante"]', 'Según lo guardado')
            // Publication says who sees the vacancy, as it was saved.
            ->assertScript('() => [...document.querySelectorAll(\'nav[aria-label="Secciones de la vacante"] a\')].find((a) => a.textContent.startsWith("Publicación"))?.querySelector("span:last-child")?.textContent ?? ""', 'Pública');
    }
})->with([375, 1024, 1350]);

it('lines the interview kits up with the column of the form beside the index', function (): void {
    $vacancy = openVacancyForBrowser();
    $page = resizeTo(visitPage('recruitment/vacancy-edit', "/admin/acme/recruitment/vacancies/{$vacancy->id}/edit"), 1350);
    // The columns of the form (beside the index) and those the kits sit in: the same, so their right edges meet.
    $columns = '() => [document.querySelector(\'[aria-labelledby="vacancy-job"]\').closest("form"), document.querySelector(\'[data-test="kit-column"]\')].map((box) => getComputedStyle(box).gridTemplateColumns).join(" | ")';

    $page->assertScript("() => { const [form, kits] = ({$columns})().split(' | '); return form !== 'none' && form === kits; }", true);
});

it('keeps the state of each section of the index on one line', function (): void {
    $vacancy = openVacancyForBrowser();
    $page = resizeTo(visitPage('recruitment/vacancy-edit', "/admin/acme/recruitment/vacancies/{$vacancy->id}/edit"), 1350);

    $page->assertScript('() => [...document.querySelectorAll(\'nav[aria-label="Secciones de la vacante"] a > span:last-child\')].every((state) => state.getBoundingClientRect().height < parseFloat(getComputedStyle(state).lineHeight) * 1.5)', true);
});
