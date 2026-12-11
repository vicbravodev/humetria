<?php

declare(strict_types=1);

use App\Modules\Recruitment\Actions\EnsureRecruitmentDefaults;
use App\Modules\Recruitment\Enums\ConsentPurpose;
use App\Modules\Recruitment\Enums\CriterionKind;
use App\Modules\Recruitment\Enums\Disposition;
use App\Modules\Recruitment\Enums\StageType;
use App\Modules\Recruitment\Models\AiAssessment;
use App\Modules\Recruitment\Models\Application;
use App\Modules\Recruitment\Models\Candidate;
use App\Modules\Recruitment\Models\CandidateConsent;
use App\Modules\Recruitment\Models\CandidateFile;
use App\Modules\Recruitment\Models\JobCriterion;
use App\Modules\Recruitment\Models\PipelineStage;
use App\Modules\Recruitment\Models\StageTransition;
use App\Modules\Recruitment\Models\Vacancy;
use App\Modules\Tenancy\Models\Tenant;

// Light and dark, on a desktop and on a phone.
$candidateLooks = [
    'light' => [false, false],
    'dark' => [true, false],
    'light, phone' => [false, true],
    'dark, phone' => [true, true],
];

/** A candidate in «Filtro» of an open vacancy, with a CV, what the AI read of it and the notice they accepted. */
function candidateForBrowser(): Candidate
{
    signInToPanel();
    $tenant = Tenant::query()->where('slug', 'acme')->firstOrFail();
    workIn($tenant);
    resolve(EnsureRecruitmentDefaults::class)->handle();
    $vacancy = Vacancy::factory()->open()->create(['tenant_id' => $tenant->id, 'title' => 'Técnico de mantenimiento eléctrico']);

    foreach ([['Postulados', StageType::Applied], ['Filtro', StageType::Screening], ['Entrevista', StageType::Interview], ['Oferta', StageType::Offer], ['Contratados', StageType::Hired]] as $position => [$name, $type]) {
        PipelineStage::factory()->create(['tenant_id' => $tenant->id, 'vacancy_id' => $vacancy->id, 'pipeline_template_id' => null, 'name' => $name, 'type' => $type, 'position' => $position]);
    }

    $candidate = Candidate::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Óscar Medina Ruiz', 'email' => 'oscar@example.com']);
    $application = Application::factory()->create([
        'tenant_id' => $tenant->id, 'vacancy_id' => $vacancy->id, 'candidate_id' => $candidate->id,
        'pipeline_stage_id' => PipelineStage::query()->where('vacancy_id', $vacancy->id)->where('type', StageType::Screening)->valueOrFail('id'),
    ]);
    StageTransition::factory()->create(['tenant_id' => $tenant->id, 'vacancy_id' => $vacancy->id, 'application_id' => $application->id, 'from_type' => null, 'to_type' => StageType::Applied, 'source_id' => $application->source_id, 'actor_key' => 'candidate', 'occurred_at' => now()->subDay()]);
    CandidateFile::factory()->create(['tenant_id' => $tenant->id, 'candidate_id' => $candidate->id, 'original_name' => 'cv-2025.pdf', 'created_at' => now()->subMonths(6)]);
    CandidateFile::factory()->create(['tenant_id' => $tenant->id, 'candidate_id' => $candidate->id, 'application_id' => $application->id, 'original_name' => 'CV-Oscar-Medina.pdf', 'text_status' => 'ok']);
    $earlier = Vacancy::factory()->create(['tenant_id' => $tenant->id, 'title' => 'Operador de montacargas']);
    Application::factory()->create(['tenant_id' => $tenant->id, 'vacancy_id' => $earlier->id, 'candidate_id' => $candidate->id, 'applied_at' => now()->subMonths(6), 'disposition' => Disposition::Withdrawn, 'disposed_at' => now()->subMonths(5)]);
    $criterion = JobCriterion::factory()->create(['tenant_id' => $tenant->id, 'vacancy_id' => $vacancy->id, 'text' => 'Constancia DC-3 vigente', 'kind' => CriterionKind::Required]);
    AiAssessment::factory()->create(['tenant_id' => $tenant->id, 'application_id' => $application->id, 'met_count' => 1, 'criteria_count' => 1, 'verdicts' => [['criterion_id' => $criterion->id, 'verdict' => 'meets', 'quote' => 'Constancia DC-3 vigente a 2027.']]]);
    CandidateConsent::factory()->create(['tenant_id' => $tenant->id, 'candidate_id' => $candidate->id, 'purpose' => ConsentPurpose::Process, 'notice_version' => 3]);
    CandidateConsent::factory()->create(['tenant_id' => $tenant->id, 'candidate_id' => $candidate->id, 'purpose' => ConsentPurpose::AiAssessmentNotice, 'notice_version' => 3]);

    return $candidate;
}

it('shows the page of a candidate', function (bool $dark, bool $mobile): void {
    $candidate = candidateForBrowser();

    visitPage('recruitment/candidate', "/admin/acme/recruitment/candidates/{$candidate->id}", $dark, $mobile)
        ->assertSee('Óscar Medina Ruiz')
        ->assertSee('En Filtro')
        ->assertSee('Mover a Entrevista')
        ->assertSee('Cumple 1 de 1')
        ->assertSee('Punto de partida. La decisión es de quien entrevista.')
        ->assertSee('Descargar CV')
        ->assertSee('versión 2 de 2')
        ->assertSee('Operador de montacargas')
        ->assertSee('Se postuló')
        ->assertSee('Proceso de selección: aceptó')
        ->assertNoJavaScriptErrors()
        ->assertScript(cspViolations(), '[]');
})->with($candidateLooks);

it('opens the page of a candidate from their card on the board', function (): void {
    $candidate = candidateForBrowser();
    $vacancy = Vacancy::query()->where('title', 'Técnico de mantenimiento eléctrico')->sole();

    visitPage('recruitment/vacancy', "/admin/acme/recruitment/vacancies/{$vacancy->id}?stage=screening")
        ->click('Óscar Medina Ruiz')
        ->assertSee('Candidato · Técnico de mantenimiento eléctrico')
        ->assertScript(currentInertiaComponent('recruitment/candidate'), 'recruitment/candidate')
        ->assertScript('() => window.location.pathname', "/admin/acme/recruitment/candidates/{$candidate->id}")
        ->assertNoJavaScriptErrors();
});

it('moves the application in focus to its next stage', function (): void {
    $candidate = candidateForBrowser();

    visitPage('recruitment/candidate', "/admin/acme/recruitment/candidates/{$candidate->id}")
        ->click('Mover a Entrevista')
        ->assertSee('1 postulación movida a Entrevista.')
        ->assertSee('En Entrevista')
        ->assertNoJavaScriptErrors();
});

it('rejects the application in focus with a reason from its menu', function (): void {
    $candidate = candidateForBrowser();

    visitPage('recruitment/candidate', "/admin/acme/recruitment/candidates/{$candidate->id}")
        ->click('[aria-label="Más acciones de Óscar Medina Ruiz"]')
        ->click('Rechazar con motivo')
        ->assertSee('Rechazar 1 postulación')
        ->click('#reject-reason')
        ->click('#reject-reason-options-0')
        ->click('[role="dialog"] button[type="submit"]')
        ->assertSee('1 postulación rechazada.')
        ->assertSee('Rechazada en Filtro')
        ->assertNoJavaScriptErrors();
});

it('schedules an interview from the page of a candidate, with whoever of the team interviews', function (): void {
    $candidate = candidateForBrowser();
    $vacancy = Vacancy::query()->where('title', 'Técnico de mantenimiento eléctrico')->sole();
    $me = App\Models\User::query()->findOrFail(auth()->id());
    $me->update(['name' => 'Laura Garza']);
    App\Modules\Recruitment\Models\VacancyInterviewer::factory()->create(['tenant_id' => $vacancy->tenant_id, 'vacancy_id' => $vacancy->id, 'interviewer_key' => "user:{$me->id}"]);

    visitPage('recruitment/candidate', "/admin/acme/recruitment/candidates/{$candidate->id}")
        ->press('Agendar entrevista')
        ->assertSee('La persona candidata y quienes entrevistan reciben la invitación para su calendario.')
        ->fill('#interview-date', '02/03/2027')
        ->fill('#interview-starts', '12:00')
        ->fill('#interview-ends', '13:00')
        ->fill('#interview-location', 'Planta Escobedo, sala 2')
        ->click('label:has-text("Laura Garza · Panel")')
        ->press('Agendar y enviar')
        ->assertSee('Entrevista agendada.')
        ->assertNoJavaScriptErrors()
        ->assertScript(cspViolations(), '[]');

    $interview = App\Modules\Recruitment\Models\Interview::query()->sole();
    expect($interview->starts_at->toIso8601String())->toBe('2027-03-02T18:00:00+00:00')
        ->and($interview->location)->toBe('Planta Escobedo, sala 2');
});

/** An interview of the candidate in three days, at noon, with nobody scored yet. */
function interviewForBrowser(Candidate $candidate): App\Modules\Recruitment\Models\Interview
{
    $vacancy = Vacancy::query()->where('title', 'Técnico de mantenimiento eléctrico')->sole();
    $starts = now()->addDays(3)->setTime(18, 0);

    return App\Modules\Recruitment\Models\Interview::factory()->create([
        'tenant_id' => $vacancy->tenant_id, 'application_id' => Application::query()->where('candidate_id', $candidate->id)->where('vacancy_id', $vacancy->id)->valueOrFail('id'),
        'pipeline_stage_id' => PipelineStage::query()->where('vacancy_id', $vacancy->id)->where('type', StageType::Interview)->valueOrFail('id'),
        'starts_at' => $starts, 'ends_at' => $starts->addHour(), 'location' => 'Planta Escobedo, sala 2',
    ]);
}

it('cancels an interview from the page of a candidate, only after confirming', function (bool $dark, bool $mobile): void {
    $candidate = candidateForBrowser();
    $interview = interviewForBrowser($candidate);

    visitPage('recruitment/candidate', "/admin/acme/recruitment/candidates/{$candidate->id}", $dark, $mobile)
        ->click('[aria-label="Más acciones de Óscar Medina Ruiz"]')
        ->click('Cambiar fecha de la entrevista')
        ->press('Cancelar entrevista')
        ->assertSee('¿Cancelar la entrevista?')
        ->assertSee('Avisamos a la persona candidata por correo y WhatsApp, y a quienes entrevistan por correo; la entrevista sale de su calendario. Para verla de nuevo, agenda otra.')
        ->click('[role="dialog"]:has-text("¿Cancelar la entrevista?") button:has-text("Cancelar entrevista")')
        ->assertSee('Entrevista cancelada. Avisamos a la persona candidata y a quienes entrevistan.')
        ->assertNoJavaScriptErrors()
        ->assertScript(cspViolations(), '[]');

    expect($interview->refresh()->cancelled_at)->not->toBeNull();
})->with([
    'light' => [false, false],
    'dark, phone' => [true, true],
]);

it('opens «Agendar entrevista» on a phone in the dark', function (): void {
    $candidate = candidateForBrowser();

    visitPage('recruitment/candidate', "/admin/acme/recruitment/candidates/{$candidate->id}", true, true)
        ->press('Agendar entrevista')
        ->assertSee('Enlace de la videollamada')
        ->assertSee('La vacante aún no tiene entrevistadores.')
        ->assertNoJavaScriptErrors()
        ->assertScript(cspViolations(), '[]');
});

it('gives my scorecard: each question with its anchors, the recommendation with no middle point, and then the others show', function (bool $dark, bool $mobile): void {
    $candidate = candidateForBrowser();
    $vacancy = Vacancy::query()->where('title', 'Técnico de mantenimiento eléctrico')->sole();
    $me = App\Models\User::query()->findOrFail(auth()->id());
    $me->update(['name' => 'Laura Garza']);
    $stage = PipelineStage::query()->where('vacancy_id', $vacancy->id)->where('type', StageType::Interview)->sole();
    $kit = App\Modules\Recruitment\Models\InterviewKit::factory()->create(['tenant_id' => $vacancy->tenant_id, 'pipeline_stage_id' => $stage->id]);
    $criterion = JobCriterion::query()->where('vacancy_id', $vacancy->id)->sole();
    $question = App\Modules\Recruitment\Models\KitQuestion::factory()->create(['tenant_id' => $vacancy->tenant_id, 'interview_kit_id' => $kit->id, 'job_criterion_id' => $criterion->id, 'text' => '¿Qué pasos sigue antes de abrir un tablero energizado?', 'anchors' => ['No lo demuestra', 'Lo hace con ayuda', 'Lo hace solo', 'Lo enseña a otros']]);
    $interview = App\Modules\Recruitment\Models\Interview::factory()->create(['tenant_id' => $vacancy->tenant_id, 'application_id' => Application::query()->where('candidate_id', $candidate->id)->where('vacancy_id', $vacancy->id)->valueOrFail('id'), 'pipeline_stage_id' => $stage->id]);
    $boss = App\Modules\Organization\Models\Employee::factory()->create(['tenant_id' => $vacancy->tenant_id, 'name' => 'Jesús Treviño']);
    App\Modules\Recruitment\Models\InterviewInterviewer::factory()->create(['tenant_id' => $vacancy->tenant_id, 'interview_id' => $interview->id, 'interviewer_key' => "user:{$me->id}"]);
    App\Modules\Recruitment\Models\InterviewInterviewer::factory()->create(['tenant_id' => $vacancy->tenant_id, 'interview_id' => $interview->id, 'interviewer_key' => "employee:{$boss->id}"]);
    App\Modules\Recruitment\Models\Scorecard::factory()->create(['tenant_id' => $vacancy->tenant_id, 'interview_id' => $interview->id, 'interviewer_key' => "employee:{$boss->id}", 'scores' => [$question->id => 4], 'recommendation' => App\Modules\Recruitment\Enums\Recommendation::StrongYes]);

    visitPage('recruitment/candidate', "/admin/acme/recruitment/candidates/{$candidate->id}", $dark, $mobile)
        ->assertSee('Evaluaciones de quienes entrevistan')
        ->assertSee('Por enviar')
        ->assertSee('Enviada')
        ->assertDontSee('Definitivamente sí')
        ->press('Dar mi evaluación')
        ->assertSee('Constancia DC-3 vigente')
        ->assertSee('3 · Lo hace solo')
        ->click('label:has-text("3 · Lo hace solo")')
        ->click('label:has(input[name="recommendation"][value="yes"])')
        ->fill('#scorecard-notes', 'Conoce el bloqueo y etiquetado.')
        ->press('Enviar mi evaluación')
        ->assertSee('Evaluación enviada.')
        ->assertSee('Definitivamente sí')
        ->assertSee('Notas para Recursos Humanos: Conoce el bloqueo y etiquetado.')
        ->assertDontSee('Dar mi evaluación')
        ->assertNoJavaScriptErrors()
        ->assertScript(cspViolations(), '[]');

    expect(App\Modules\Recruitment\Models\Scorecard::query()->where('interviewer_key', "user:{$me->id}")->sole()->scores)->toBe([$question->id => 3]);
})->with(['light' => [false, false], 'dark, phone' => [true, true]]);

it('marking as internal an employee who already has their candidate offers to see it or join the two (R23)', function (): void {
    $candidate = candidateForBrowser();
    $tenant = Tenant::query()->where('slug', 'acme')->firstOrFail();
    $pedro = App\Modules\Organization\Models\Employee::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Óscar Medina Ruiz']);
    $theirs = Candidate::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Óscar Medina Ruiz', 'email' => null, 'employee_id' => $pedro->id]);

    visitPage('recruitment/candidate', "/admin/acme/recruitment/candidates/{$candidate->id}")
        ->click('[aria-label="Más acciones de Óscar Medina Ruiz"]')
        ->click('Marcar como empleado interno')
        ->click('#internal-employee')
        ->click('#internal-employee-options-0')
        ->click('[role="dialog"] button[type="submit"]')
        ->assertSee('Esa persona ya tiene su candidatura:')
        ->assertSee('Ver a Óscar Medina Ruiz')
        ->click('Unir las dos candidaturas')
        ->assertSee('Se unieron las dos candidaturas.')
        ->assertScript('() => window.location.pathname', "/admin/acme/recruitment/candidates/{$theirs->id}")
        ->assertNoJavaScriptErrors();
});

it('offers «Evaluar de nuevo» where the AI may read the CV', function (): void {
    $candidate = candidateForBrowser();
    Vacancy::query()->where('title', 'Técnico de mantenimiento eléctrico')->update(['ai_enabled' => true]);
    CandidateFile::query()->where('original_name', 'CV-Oscar-Medina.pdf')->sole()->update(['extracted_text' => 'Técnico electricista. Constancia DC-3 vigente a 2027.']);

    visitPage('recruitment/candidate', "/admin/acme/recruitment/candidates/{$candidate->id}")
        ->assertSee('Cumple 1 de 1')
        ->assertSee('Punto de partida. La decisión es de quien entrevista.')
        ->assertSee('Evaluar de nuevo')
        ->assertNoJavaScriptErrors();
});

it('assesses the CV when RH presses «Evaluar con IA», as a starting point', function (): void {
    $candidate = candidateForBrowser();
    AiAssessment::query()->delete();
    Vacancy::query()->where('title', 'Técnico de mantenimiento eléctrico')->update(['ai_enabled' => true]);
    CandidateFile::query()->where('original_name', 'CV-Oscar-Medina.pdf')->sole()->update(['extracted_text' => 'Técnico electricista. Constancia DC-3 vigente a 2027.']);
    App\Modules\Recruitment\Agents\CandidateAssessor::fake(fn (): array => ['verdicts' => [['criterion' => 1, 'verdict' => 'meets', 'quote' => 'Constancia DC-3 vigente a 2027.']]]);

    visitPage('recruitment/candidate', "/admin/acme/recruitment/candidates/{$candidate->id}")
        ->press('Evaluar con IA')
        ->assertSee('Cumple 1 de 1')
        ->assertSee('«Constancia DC-3 vigente a 2027.»')
        ->assertSee('Punto de partida. La decisión es de quien entrevista.')
        ->assertSee('Evaluar de nuevo')
        ->assertNoJavaScriptErrors();
});

it('keeps every crumb of a long trail readable, folding the middle ones into «…»', function (): void {
    $candidate = candidateForBrowser();
    $page = visitPage('recruitment/candidate', "/admin/acme/recruitment/candidates/{$candidate->id}");
    // The crumbs on screen (not «…») narrower than three letters: a crumb squeezed to nothing.
    $squeezed = '() => Array.from(document.querySelectorAll(\'nav[aria-label="Ruta"] li:not(:has(button))\')).filter((crumb) => crumb.offsetWidth > 0 && crumb.offsetWidth < 28).length';

    foreach ([1024, 1350] as $width) {
        resizeTo($page, $width)->assertScript($squeezed, 0);
    }

    $page->assertSeeIn('nav[aria-label="Ruta"]', 'Óscar Medina Ruiz')
        ->click('nav[aria-label="Ruta"] button[aria-label="Ver la ruta completa"]')
        ->assertSeeIn('[role="menu"]', 'Reclutamiento')
        ->assertSeeIn('[role="menu"]', 'Vacantes')
        // A group of the menu without its own page folds too: the crumbs on screen are the vacancy and the candidate.
        ->assertSeeIn('[role="menu"]', 'Personas')
        ->assertNoJavaScriptErrors();
});

it('opens «Hacer oferta» with the floor of the vacancy\'s range and the range under the salary', function (): void {
    $candidate = candidateForBrowser();
    Vacancy::query()->where('title', 'Técnico de mantenimiento eléctrico')->update(['salary_min_cents' => 38_000, 'salary_max_cents' => 42_000, 'salary_unit' => 'DAY']);

    visitPage('recruitment/candidate', "/admin/acme/recruitment/candidates/{$candidate->id}")
        ->press('Hacer oferta')
        ->assertSee("Rango de la vacante: \$380.00\u{A0}MXN a \$420.00\u{A0}MXN al día")
        ->assertValue('#salary', '380')
        ->assertNoJavaScriptErrors();
});

it('leads the header with the step the offer asks for: «Ver oferta» while it waits, «Contratar» once accepted', function (): void {
    $candidate = candidateForBrowser();
    $application = Application::query()->where('candidate_id', $candidate->id)->where('disposition', Disposition::Active)->sole();
    $offer = Database\Factories\Recruitment\OfferFactory::new()->sent()->createOne(['tenant_id' => $application->tenant_id, 'application_id' => $application->id]);
    $url = "/admin/acme/recruitment/candidates/{$candidate->id}";

    visitPage('recruitment/candidate', $url)
        ->assertSeeIn('header:has(h1)', 'Ver oferta')
        ->assertDontSeeIn('header:has(h1)', 'Agendar entrevista');

    $offer->update(['status' => App\Modules\Recruitment\Enums\OfferStatus::Accepted, 'answered_at' => now(), 'answered_by' => 'candidate']);

    visitPage('recruitment/candidate', $url)
        ->assertSeeIn('header:has(h1)', 'Contratar')
        ->assertDontSeeIn('header:has(h1)', 'Agendar entrevista')
        ->assertDontSeeIn('header:has(h1)', 'Ver oferta')
        ->assertNoJavaScriptErrors();
});

it('takes a hired candidate to their onboarding file from the header', function (): void {
    $candidate = candidateForBrowser();
    $application = Application::query()->where('candidate_id', $candidate->id)->where('disposition', Disposition::Active)->sole();
    $employee = App\Modules\Organization\Models\Employee::factory()->create(['tenant_id' => $application->tenant_id]);
    $application->update(['disposition' => Disposition::Hired, 'employee_id' => $employee->id, 'disposed_at' => now()]);
    $file = Database\Factories\Onboarding\OnboardingFileFactory::new()->createOne(['tenant_id' => $application->tenant_id, 'employee_id' => $employee->id]);

    visitPage('recruitment/candidate', "/admin/acme/recruitment/candidates/{$candidate->id}")
        ->assertSeeIn('header:has(h1)', 'Ver expediente de ingreso')
        ->click('Ver expediente de ingreso')
        ->assertPathIs("/admin/acme/onboarding/files/{$file->id}")
        ->assertNoJavaScriptErrors();
});

it('says in one line at the foot that the AI is off, instead of a card on top', function (): void {
    $candidate = candidateForBrowser();
    AiAssessment::query()->delete();
    Vacancy::query()->where('title', 'Técnico de mantenimiento eléctrico')->update(['ai_enabled' => false]);

    visitPage('recruitment/candidate', "/admin/acme/recruitment/candidates/{$candidate->id}")
        ->assertSee('La IA está apagada para esta vacante o para la empresa.')
        ->assertMissing('#ai')
        ->assertNoJavaScriptErrors();
});

it('shows every column of the scorecards, notes to their end, from a tablet to a wide screen', function (): void {
    $candidate = candidateForBrowser();
    $vacancy = Vacancy::query()->where('title', 'Técnico de mantenimiento eléctrico')->sole();
    $stage = PipelineStage::query()->where('vacancy_id', $vacancy->id)->where('type', StageType::Interview)->sole();
    $interview = App\Modules\Recruitment\Models\Interview::factory()->create(['tenant_id' => $vacancy->tenant_id, 'application_id' => Application::query()->where('candidate_id', $candidate->id)->where('vacancy_id', $vacancy->id)->valueOrFail('id'), 'pipeline_stage_id' => $stage->id]);

    foreach (['Mariana Ochoa Villaseñor', 'Arturo Núñez Salinas'] as $name) {
        $person = App\Modules\Organization\Models\Employee::factory()->create(['tenant_id' => $vacancy->tenant_id, 'name' => $name]);
        App\Modules\Recruitment\Models\InterviewInterviewer::factory()->create(['tenant_id' => $vacancy->tenant_id, 'interview_id' => $interview->id, 'interviewer_key' => "employee:{$person->id}"]);
        App\Modules\Recruitment\Models\Scorecard::factory()->create(['tenant_id' => $vacancy->tenant_id, 'interview_id' => $interview->id, 'interviewer_key' => "employee:{$person->id}", 'recommendation' => App\Modules\Recruitment\Enums\Recommendation::StrongYes, 'notes' => 'Ya trabajó en prensas como las nuestras. Detendría la línea ante una pieza mala y avisaría al supervisor.']);
    }

    $page = visitPage('recruitment/candidate', "/admin/acme/recruitment/candidates/{$candidate->id}")->assertSee('Definitivamente sí');
    $whole = '() => { const frame = document.querySelector(\'[aria-labelledby="scorecards"] [data-slot="table-container"]\'); return frame.scrollWidth <= frame.clientWidth; }';

    foreach ([1024, 1280, 1350, 1440, 2000] as $width) {
        resizeTo($page, $width)->assertScript($whole, true);
    }
});

it('keeps one column up to 1280 px, so the history reads in whole lines', function (): void {
    $candidate = candidateForBrowser();
    $page = visitPage('recruitment/candidate', "/admin/acme/recruitment/candidates/{$candidate->id}");
    // The width of the text of the first moment of the history.
    $what = '() => Math.round(document.querySelector(\'[aria-labelledby="history"] li > span:last-child\').getBoundingClientRect().width)';

    resizeTo($page, 1024)->assertScript("() => ({$what})() > 400", true);
});

it('chooses the area of a hire among the company\'s, starting from the vacancy\'s', function (): void {
    $candidate = candidateForBrowser();
    $application = Application::query()->where('candidate_id', $candidate->id)->where('disposition', Disposition::Active)->sole();
    Vacancy::query()->whereKey($application->vacancy_id)->update(['area' => 'Mantenimiento']);
    App\Modules\Organization\Models\Area::factory()->create(['tenant_id' => $application->tenant_id, 'name' => 'Producción turno 1']);
    // The CVs of this setup are rows without a file: the hire would copy them into the onboarding file.
    CandidateFile::query()->delete();
    App\Modules\Recruitment\Models\VacancyOpening::factory()->create(['tenant_id' => $application->tenant_id, 'vacancy_id' => $application->vacancy_id]);
    Database\Factories\Recruitment\OfferFactory::new()->accepted()->createOne(['tenant_id' => $application->tenant_id, 'application_id' => $application->id]);

    visitPage('recruitment/candidate', "/admin/acme/recruitment/candidates/{$candidate->id}")
        ->click('header:has(h1) button:has-text("Contratar")')
        ->assertSeeIn('#hire-area[data-slot="combobox"]', 'Mantenimiento')
        ->click('#hire-area')
        ->assertSee('Producción turno 1')
        ->assertNoJavaScriptErrors();
});

it('never runs the last crumb under the search box, shortening it instead', function (): void {
    $candidate = candidateForBrowser();
    $candidate->update(['name' => 'Marisol Quintero Aguayo de la Fuente Villarreal']);
    $page = visitPage('recruitment/candidate', "/admin/acme/recruitment/candidates/{$candidate->id}");
    // Whether the right edge of the last crumb stays left of the search box.
    $clear = '() => { const crumbs = [...document.querySelectorAll(\'nav[aria-label="Ruta"] li\')]; const last = crumbs[crumbs.length - 1].getBoundingClientRect(); return last.right <= document.querySelector(\'[data-test="command-palette"]\').getBoundingClientRect().left; }';

    foreach ([1024, 1350] as $width) {
        resizeTo($page, $width)->assertScript($clear, true);
    }
});

it('hires into the area chosen in «Contratar», and into a new one added there', function (string $choice, string $area): void {
    $candidate = candidateForBrowser();
    $application = Application::query()->where('candidate_id', $candidate->id)->where('disposition', Disposition::Active)->sole();
    Vacancy::query()->whereKey($application->vacancy_id)->update(['area' => 'Mantenimiento', 'work_center_id' => App\Modules\Tenancy\Models\WorkCenter::factory()->create(['tenant_id' => $application->tenant_id])->id]);
    App\Modules\Organization\Models\Area::factory()->create(['tenant_id' => $application->tenant_id, 'name' => 'Producción turno 1']);
    // The CVs of this setup are rows without a file: the hire would copy them into the onboarding file.
    CandidateFile::query()->delete();
    App\Modules\Recruitment\Models\VacancyOpening::factory()->create(['tenant_id' => $application->tenant_id, 'vacancy_id' => $application->vacancy_id]);
    Database\Factories\Recruitment\OfferFactory::new()->accepted()->createOne(['tenant_id' => $application->tenant_id, 'application_id' => $application->id]);

    visitPage('recruitment/candidate', "/admin/acme/recruitment/candidates/{$candidate->id}")
        ->click('header:has(h1) button:has-text("Contratar")')
        ->click('#hire-area')
        ->type('[role="dialog"] input[role="combobox"]', $choice)
        ->click("[role=\"option\"]:has-text(\"{$area}\")")
        ->click('Mujer')
        ->click('[role="dialog"] button[type="submit"]')
        ->assertSee('ya es parte de la empresa')
        ->assertNoJavaScriptErrors();

    expect(resolve(App\Modules\Organization\Contracts\Roster::class)->find((string) Application::query()->whereKey($application->id)->value('employee_id'))?->areaName)->toBe($area);
})->with([
    'an area of the company' => ['Producción', 'Producción turno 1'],
    'a new one' => ['Almacén norte', 'Almacén norte'],
]);

it('says nothing of the AI being off for a candidate already hired', function (): void {
    $candidate = candidateForBrowser();
    $application = Application::query()->where('candidate_id', $candidate->id)->where('disposition', Disposition::Active)->sole();
    AiAssessment::query()->delete();
    Vacancy::query()->whereKey($application->vacancy_id)->update(['ai_enabled' => false]);
    $application->update(['disposition' => Disposition::Hired, 'employee_id' => App\Modules\Organization\Models\Employee::factory()->create(['tenant_id' => $application->tenant_id])->id, 'disposed_at' => now()]);

    visitPage('recruitment/candidate', "/admin/acme/recruitment/candidates/{$candidate->id}")
        ->assertSee('Óscar Medina Ruiz')
        ->assertDontSee('La IA está apagada')
        ->assertNoJavaScriptErrors();
});

it('says the candidate accepted the offer in the badge of the header, as the board does', function (): void {
    $candidate = candidateForBrowser();
    $application = Application::query()->where('candidate_id', $candidate->id)->where('disposition', Disposition::Active)->sole();
    Database\Factories\Recruitment\OfferFactory::new()->accepted()->createOne(['tenant_id' => $application->tenant_id, 'application_id' => $application->id]);

    visitPage('recruitment/candidate', "/admin/acme/recruitment/candidates/{$candidate->id}")
        ->assertSeeIn('header:has(h1) [data-slot="badge"]', 'Aceptó la oferta')
        ->assertNoJavaScriptErrors();
});

it('says in «Postulaciones» that the candidate accepted the offer, as the header does', function (): void {
    $candidate = candidateForBrowser();
    $application = Application::query()->where('candidate_id', $candidate->id)->where('disposition', Disposition::Active)->sole();
    Database\Factories\Recruitment\OfferFactory::new()->accepted()->createOne(['tenant_id' => $application->tenant_id, 'application_id' => $application->id]);

    visitPage('recruitment/candidate', "/admin/acme/recruitment/candidates/{$candidate->id}")
        ->assertSeeIn('[aria-labelledby="applications"]', 'Aceptó la oferta')
        ->assertDontSeeIn('[aria-labelledby="applications"]', 'En Filtro')
        ->assertNoJavaScriptErrors();
});
