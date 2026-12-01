<?php

declare(strict_types=1);

use App\Modules\Recruitment\Actions\EnsureRecruitmentDefaults;
use App\Modules\Recruitment\Enums\Disposition;
use App\Modules\Recruitment\Enums\StageType;
use App\Modules\Recruitment\Models\Application;
use App\Modules\Recruitment\Models\Candidate;
use App\Modules\Recruitment\Models\DataRequest;
use App\Modules\Recruitment\Models\PipelineStage;
use App\Modules\Recruitment\Models\Vacancy;
use App\Modules\Recruitment\Notifications\CandidateLink;
use App\Modules\Recruitment\Support\CandidateLinks;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Support\Facades\Notification;

// The candidate's personal link, from the phone: the link of the email, «Ver mi postulación», the status and what they may
// do there; and a link that no longer works, with the way to ask for another.

beforeEach(function (): void {
    Notification::fake();
    $tenant = Tenant::factory()->create(['slug' => 'acme', 'trade_name' => 'Aceros del Norte']);
    workIn($tenant);
    resolve(EnsureRecruitmentDefaults::class)->handle();
    $vacancy = Vacancy::factory()->open()->create(['tenant_id' => $tenant->id, 'title' => 'Técnico de mantenimiento eléctrico', 'slug' => 'tecnico']);

    foreach (StageType::cases() as $position => $type) {
        PipelineStage::factory()->create(['tenant_id' => $tenant->id, 'vacancy_id' => $vacancy->id, 'pipeline_template_id' => null, 'type' => $type, 'name' => "Etapa {$position}", 'position' => $position]);
    }

    $this->candidate = Candidate::factory()->create(['tenant_id' => $tenant->id, 'email' => 'rogelio@example.com']);
    $this->application = Application::factory()->create([
        'tenant_id' => $tenant->id, 'candidate_id' => $this->candidate->id, 'vacancy_id' => $vacancy->id,
        'pipeline_stage_id' => PipelineStage::query()->withoutGlobalScopes()->where('vacancy_id', $vacancy->id)->where('type', StageType::Interview)->valueOrFail('id'),
    ]);
});

it('the candidate opens their link, follows their application, asks for their data and withdraws', function (bool $dark): void {
    $url = (string) parse_url(resolve(CandidateLinks::class)->issue($this->candidate), PHP_URL_PATH);

    visitPage('recruitment/public/link', $url, $dark, mobile: true)->assertSee('Su enlace está listo');

    $page = visitPage('recruitment/public/status', $url, $dark, mobile: true, reach: fn ($page) => $page->press('Ver mi postulación')->assertSee('Sus datos y su decisión'))
        ->assertSee('Su postulación')
        ->assertSee('Técnico de mantenimiento eléctrico')
        ->assertSee('Etapa 3 de 6')
        ->assertDontSee('Etapa 2');

    $page->press('Pedir mis datos')->assertSee('Lo pidió el');
    $page->press('Me opongo a la revisión con IA')->assertSee('Una persona revisa su CV, sin herramientas de IA.');
    $page->press('Retirar mi postulación')->assertSee('¿Retirar su postulación?');
    $page->click('[role="dialog"] button:has-text("Retirar mi postulación")')->assertSee('Retiró su postulación el');
    pageIsHealthy($page, true);

    expect($this->application->fresh()?->disposition)->toBe(Disposition::Withdrawn)
        ->and(DataRequest::query()->withoutGlobalScopes()->count())->toBe(1)
        ->and($this->candidate->opposesAi())->toBeTrue();
})->with(['light' => [false], 'dark' => [true]]);

it('the candidate asks to correct, to oppose and to erase their data, and leaves the talent pool, from the phone', function (bool $dark): void {
    App\Modules\Recruitment\Models\CandidateConsent::factory()->create(['tenant_id' => $this->candidate->tenant_id, 'candidate_id' => $this->candidate->id, 'purpose' => App\Modules\Recruitment\Enums\ConsentPurpose::TalentPool, 'given_at' => now()->subMonth()]);
    $url = (string) parse_url(resolve(CandidateLinks::class)->issue($this->candidate), PHP_URL_PATH);

    $page = visitPage('recruitment/public/status', $url, $dark, mobile: true, reach: fn ($page) => $page->press('Ver mi postulación')->assertSee('Sus datos y su decisión'));

    $page->click('button:has-text("Corregir mis datos")')->assertSee('Qué hay que corregir');
    $page->click('[role="dialog"] button:has-text("Enviar solicitud")')->assertSee('Escriba qué dato hay que corregir.');
    $page->fill('#request-details', 'Mi teléfono cambió: ahora es 81 2345 6789.')
        ->click('[role="dialog"] button:has-text("Enviar solicitud")')->assertSee('En camino');
    $page->click('button:has-text("Oponerme")')->fill('#request-details', 'Solo para esta vacante.')
        ->click('[role="dialog"] button:has-text("Enviar solicitud")')->assertDontSee('A qué uso se opone');
    $page->click('button:has-text("Pedir que los borren")')->assertSee('¿Pedir que borren sus datos?')
        ->click('[role="dialog"] button:has-text("Pedir que los borren")')->assertSee('al hacerlo, este enlace deja de abrir');
    $page->click('button:has-text("Salir de la bolsa")')->assertSee('¿Salir de la bolsa de talento?')
        ->click('[role="dialog"] button:has-text("Salir de la bolsa")')->assertSee('Salió el');
    pageIsHealthy($page, true);

    expect(DataRequest::query()->withoutGlobalScopes()->pluck('type')->map->value->sort()->values()->all())->toBe(['cancellation', 'opposition', 'rectification']);
})->with(['light' => [false], 'dark' => [true]]);

it('a link that no longer works asks for a new one by email', function (bool $dark, bool $mobile): void {
    $page = visitPage('recruitment/public/link-expired', '/empleos/acme/seguimiento/'.str_repeat('0f', 32), $dark, mobile: $mobile)
        ->assertSee('Este enlace ya no funciona')
        ->fill('#email', 'rogelio@example.com')
        ->press('Pedir un enlace nuevo')
        ->assertSee('le llega un enlace nuevo');
    pageIsHealthy($page, $mobile);

    Notification::assertSentOnDemandTimes(CandidateLink::class, 1);
})->with(['light, phone' => [false, true], 'dark, desktop' => [true, false]]);

it('the status page without the link\'s hour is the same expired screen', function (): void {
    visitPage('recruitment/public/link-expired', '/empleos/acme/seguimiento')->assertSee('Este enlace ya no funciona');
});

it('the status page reads well on a desktop', function (bool $dark): void {
    $url = (string) parse_url(resolve(CandidateLinks::class)->issue($this->candidate), PHP_URL_PATH);

    visitPage('recruitment/public/status', $url, $dark, reach: fn ($page) => $page->press('Ver mi postulación')->assertSee('Sus datos y su decisión'))
        ->assertSee('Entrevista');
})->with(['light' => [false], 'dark' => [true]]);
