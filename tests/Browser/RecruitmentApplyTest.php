<?php

declare(strict_types=1);

use App\Modules\Recruitment\Actions\EnsureRecruitmentDefaults;
use App\Modules\Recruitment\Enums\StageType;
use App\Modules\Recruitment\Enums\VacancyStatus;
use App\Modules\Recruitment\Models\Application;
use App\Modules\Recruitment\Models\Candidate;
use App\Modules\Recruitment\Models\CandidateFile;
use App\Modules\Recruitment\Models\PipelineStage;
use App\Modules\Recruitment\Models\Vacancy;
use App\Modules\Recruitment\Models\VacancyQuestion;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

// The critical path of a candidate: from the phone, the public page of a vacancy, the form, a PDF and the receipt.

beforeEach(function (): void {
    // A robot is quicker than any person: the seconds of the ticket have their own tests.
    config(['recruitment.ticket.min_seconds' => 0]);
    Storage::fake(config()->string('filesystems.recruitment_files'));
    Notification::fake();
    $tenant = Tenant::factory()->create(['slug' => 'acme', 'trade_name' => 'Aceros del Norte']);
    workIn($tenant);
    resolve(EnsureRecruitmentDefaults::class)->handle();
    $this->vacancy = Vacancy::factory()->open()->create(['tenant_id' => $tenant->id, 'title' => 'Técnico de mantenimiento eléctrico', 'slug' => 'tecnico']);
    PipelineStage::factory()->create(['tenant_id' => $tenant->id, 'vacancy_id' => $this->vacancy->id, 'pipeline_template_id' => null, 'type' => StageType::Applied, 'name' => 'Postulación', 'position' => 0]);
    VacancyQuestion::factory()->create(['tenant_id' => $tenant->id, 'vacancy_id' => $this->vacancy->id, 'text' => '¿Puede rolar turnos, incluido el nocturno?', 'knockout' => true, 'knockout_answer' => ['yes']]);
});

function fillApplication(Pest\Browser\Api\AwaitableWebpage $page): Pest\Browser\Api\AwaitableWebpage
{
    return $page->fill('#name', 'Rogelio Cantú Villarreal')
        ->fill('#email', 'rogelio.cantu@example.com')
        ->fill('#mobile', '81 1234 5678')
        ->attach('#cv', base_path('tests/fixtures/recruitment/cv.pdf'))
        ->click('Sí')
        ->click('#consent_process');
}

it('a candidate applies from the phone with a PDF and gets the receipt', function (bool $dark): void {
    $page = fillApplication(visitPage('recruitment/public/vacancy', '/empleos/acme/tecnico', $dark, mobile: true))
        ->press('Enviar mi postulación')
        ->assertSee('Recibimos su postulación')
        ->assertSee('Le enviamos un correo con la confirmación.');
    pageIsHealthy($page, true);

    $candidate = Candidate::query()->withoutGlobalScopes()->sole();

    expect($candidate->only(['name', 'email', 'mobile']))->toBe(['name' => 'Rogelio Cantú Villarreal', 'email' => 'rogelio.cantu@example.com', 'mobile' => '+528112345678'])
        ->and(Application::query()->withoutGlobalScopes()->sole()->answers)->toHaveCount(1)
        ->and(CandidateFile::query()->withoutGlobalScopes()->sole()->original_name)->toBe('cv.pdf');
})->with(['light' => [false], 'dark' => [true]]);

it('keeps what the person wrote on the page when the application does not arrive', function (): void {
    $page = fillApplication(visitPage('recruitment/public/vacancy', '/empleos/acme/tecnico', mobile: true));
    $this->vacancy->update(['status' => VacancyStatus::Closed]);

    $page->press('Enviar mi postulación')
        ->assertSee('Esta vacante ya no recibe postulaciones.')
        ->assertValue('#name', 'Rogelio Cantú Villarreal')
        ->assertValue('#email', 'rogelio.cantu@example.com')
        ->assertSee('cv.pdf');
    pageIsHealthy($page, true);

    expect(Candidate::query()->withoutGlobalScopes()->count())->toBe(0);
});
