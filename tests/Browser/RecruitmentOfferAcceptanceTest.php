<?php

declare(strict_types=1);

use App\Modules\Recruitment\Actions\EnsureRecruitmentDefaults;
use App\Modules\Recruitment\Enums\OfferStatus;
use App\Modules\Recruitment\Enums\StageType;
use App\Modules\Recruitment\Models\Application;
use App\Modules\Recruitment\Models\Candidate;
use App\Modules\Recruitment\Models\Offer;
use App\Modules\Recruitment\Models\PipelineStage;
use App\Modules\Recruitment\Models\Vacancy;
use App\Modules\Recruitment\Support\CandidateLinks;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Support\Facades\Notification;

// The critical path of an offer: the candidate reads it from their phone and accepts it from their personal link; RH sees
// the offers of the company and the one in focus with its versions.

/** A company with an open vacancy of $18,000 to $22,000, a candidate in its offer stage and the offer sent to them. */
function offerForBrowser(): Offer
{
    Notification::fake();
    $tenant = Tenant::query()->where('slug', 'acme')->first() ?? Tenant::factory()->create(['slug' => 'acme', 'trade_name' => 'Aceros del Norte']);
    workIn($tenant);
    resolve(EnsureRecruitmentDefaults::class)->handle();
    $vacancy = Vacancy::factory()->open()->create(['tenant_id' => $tenant->id, 'title' => 'Técnico de mantenimiento eléctrico', 'slug' => 'tecnico', 'salary_min_cents' => 1_800_000, 'salary_max_cents' => 2_200_000, 'salary_unit' => 'MONTH', 'schedule' => 'Lunes a sábado, 7:00 a 15:00']);

    foreach (StageType::cases() as $position => $type) {
        PipelineStage::factory()->create(['tenant_id' => $tenant->id, 'vacancy_id' => $vacancy->id, 'pipeline_template_id' => null, 'type' => $type, 'name' => "Etapa {$position}", 'position' => $position]);
    }

    $candidate = Candidate::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Jorge Alberto Salinas', 'email' => 'jorge@example.com']);
    $application = Application::factory()->create([
        'tenant_id' => $tenant->id, 'candidate_id' => $candidate->id, 'vacancy_id' => $vacancy->id,
        'pipeline_stage_id' => PipelineStage::query()->withoutGlobalScopes()->where('vacancy_id', $vacancy->id)->where('type', StageType::Offer)->valueOrFail('id'),
    ]);

    return Offer::factory()->sent()->create([
        'tenant_id' => $tenant->id, 'application_id' => $application->id, 'salary_cents' => 2_100_000, 'probation_days' => 30,
        'start_on' => now()->addWeek()->toDateString(), 'expires_at' => now()->addDays(3),
    ]);
}

it('the candidate accepts the offer from their phone', function (bool $dark): void {
    $offer = offerForBrowser();
    $candidate = Candidate::query()->findOrFail(Application::query()->findOrFail($offer->application_id)->candidate_id);
    $url = (string) parse_url(resolve(CandidateLinks::class)->issue($candidate), PHP_URL_PATH);

    $page = visitPage('recruitment/public/status', $url, $dark, mobile: true, reach: fn ($page) => $page->press('Ver mi postulación')->assertSee('Su oferta'))
        ->assertSee("\$21,000.00\u{A0}MXN al mes")
        ->assertSee('Por tiempo indeterminado, con 30 días de prueba')
        ->assertSee('Lunes a sábado, 7:00 a 15:00')
        ->assertSee('Vence el');

    $page->press('Acepto la oferta')->assertSee('¿Acepta la oferta?');
    $page->click('[role="dialog"] button:has-text("Acepto la oferta")')->assertSee('Aceptó esta oferta el');
    pageIsHealthy($page, true);

    $offer->refresh();

    expect($offer->status)->toBe(OfferStatus::Accepted)
        ->and($offer->answered_by)->toBe('candidate')
        ->and($offer->accepted_ip)->not->toBeNull()
        ->and($offer->accepted_user_agent)->not->toBeNull();
})->with(['light' => [false], 'dark' => [true]]);

it('RH sees the offers and the one in focus with its versions', function (bool $dark, bool $mobile): void {
    signInToPanel();
    $offer = offerForBrowser();

    $page = visitPage('recruitment/offers', "/admin/acme/recruitment/offers?offer={$offer->id}", $dark, $mobile)
        ->assertSee('Jorge Alberto Salinas')
        ->assertSee("\$21,000.00\u{A0}MXN al mes")
        ->assertSee('Oferta seleccionada')
        ->assertSee('Respaldo manual')
        ->assertSee('Versión 1');
    pageIsHealthy($page, $mobile);
})->with([
    'light' => [false, false],
    'dark' => [true, false],
    'light, phone' => [false, true],
    'dark, phone' => [true, true],
]);

it('says how to make the first offer when there is none', function (): void {
    signInToPanel();

    visitPage('recruitment/offers', '/admin/acme/recruitment/offers')
        ->assertSee('Aún no hay ofertas')
        ->assertNoJavaScriptErrors();
});
