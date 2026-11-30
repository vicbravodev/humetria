<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Assistant\Support\AssistantScopeFactory;
use App\Modules\Assistant\Support\Readers\SurveysReader;
use App\Modules\Assistant\Support\ToolRegistry;
use App\Modules\Assistant\Tools\GetComplianceOverview;
use App\Modules\Surveys\Contracts\SurveysStanding;
use App\Modules\Surveys\Data\SurveysSummary;
use App\Modules\Surveys\Support\SurveysStandingReader;
use App\Modules\Tenancy\Actions\CreateCompanyRole;
use App\Modules\Tenancy\Actions\GrantModule;
use App\Modules\Tenancy\Actions\RevokeModule;
use App\Modules\Tenancy\Contracts\CompanyModules;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\TenantMembership;
use App\Modules\Tenancy\Support\CompanyRoles;
use Carbon\CarbonImmutable;

mutates(SurveysReader::class, SurveysStandingReader::class);

beforeEach(function (): void {
    $this->tenant = Tenant::factory()->create();
});

function grantSurveys(Tenant $tenant): void
{
    resolve(GrantModule::class)->handle($tenant, 'custom_surveys', 'Piloto de encuestas', null, superadmin());
}

/** The surveys line of the overview for `$user`, or null when Humi does not tell it. */
function surveysLineFor(Tenant $tenant, User $user): ?array
{
    // A grant writes a module row: the company is read again, as the next request would.
    workIn($tenant->refresh());
    $scope = resolve(AssistantScopeFactory::class)->make($user);

    return array_values(array_filter(toolCard(GetComplianceOverview::class, $scope)['rows'], fn (array $row): bool => $row['key'] === 'custom_surveys'))[0] ?? null;
}

/** The standing of the surveys answers `$summary`, and remembers for whom it was asked. */
function surveysStandingAnswers(SurveysSummary $summary): object
{
    $fake = new class($summary) implements SurveysStanding
    {
        /** @var list<int> */
        public array $askedFor = [];

        public function __construct(private readonly SurveysSummary $summary) {}

        public function for(int $userId): SurveysSummary
        {
            $this->askedFor[] = $userId;

            return $this->summary;
        }
    };
    app()->instance(SurveysStanding::class, $fake);

    return $fake;
}

it('tells nothing of surveys to a company without the module', function (): void {
    expect(surveysLineFor($this->tenant, ownerOf($this->tenant)))->toBeNull();
});

it('tells nothing of surveys to whoever may not see them, even in a company with the module', function (): void {
    grantSurveys($this->tenant);
    $role = app(CreateCompanyRole::class)->handle($this->tenant, 'Solo Humi', ['use-assistant'], null, ownerOf($this->tenant));
    $person = User::factory()->create();
    TenantMembership::factory()->for($this->tenant)->for($person)->viewer()->create();
    resolve(CompanyRoles::class)->assign($person, $this->tenant, $role);

    expect(surveysLineFor($this->tenant, $person))->toBeNull()
        ->and(surveysLineFor($this->tenant, memberOf($this->tenant, TenantRole::Committee)))->toBeNull();
});

it('tells whoever sees surveys that none is open yet', function (): void {
    grantSurveys($this->tenant);

    expect(surveysLineFor($this->tenant, memberOf($this->tenant, TenantRole::Viewer)))->toBe([
        'key' => 'custom_surveys',
        'label' => 'Encuestas',
        'state' => 'not_applicable',
        'stateLabel' => 'Informativo',
        'summary' => 'No tienes aplicaciones de encuestas abiertas.',
        'link' => "/admin/{$this->tenant->slug}/surveys",
    ]);
});

it('counts only what the person asking may see', function (): void {
    grantSurveys($this->tenant);
    $fake = surveysStandingAnswers(new SurveysSummary(0, null, 0, 0, null));
    $hr = memberOf($this->tenant, TenantRole::Hr);

    surveysLineFor($this->tenant, $hr);

    expect($fake->askedFor)->toBe([$hr->id]);
});

it('tells the applications open, when the next one closes and how many answered', function (int $open, ?string $closesOn, int $invited, int $answered, string $text): void {
    grantSurveys($this->tenant);
    surveysStandingAnswers(new SurveysSummary($open, $closesOn === null ? null : CarbonImmutable::parse($closesOn), $invited, $answered, null));

    expect(surveysLineFor($this->tenant, memberOf($this->tenant, TenantRole::Hr)))->toMatchArray([
        'state' => 'in_progress',
        'stateLabel' => 'En curso',
        'summary' => $text,
    ]);
})->with([
    'one, with invitations' => [1, '2026-11-30', 12, 1, 'Tienes 1 aplicación abierta, la próxima cierra el 30 de noviembre: ha contestado 1 de 12 personas invitadas.'],
    'several, with invitations' => [3, '2026-12-04', 40, 17, 'Tienes 3 aplicaciones abiertas, la próxima cierra el 4 de diciembre: han contestado 17 de 40 personas invitadas.'],
    'by open link, without a closing day' => [1, null, 0, 9, 'Tienes 1 aplicación abierta: han contestado 9 personas.'],
    'by open link, one answer' => [2, null, 0, 1, 'Tienes 2 aplicaciones abiertas: ha contestado 1 persona.'],
]);

it('tells whether the last closed application reached the minimum of answers', function (int $open, ?bool $reached, string $state, string $text): void {
    grantSurveys($this->tenant);
    surveysStandingAnswers(new SurveysSummary($open, null, 0, 0, $reached));

    expect(surveysLineFor($this->tenant, memberOf($this->tenant, TenantRole::Hr)))->toMatchArray(['state' => $state, 'summary' => $text]);
})->with([
    'reached, none open' => [0, true, 'not_applicable', 'No tienes aplicaciones de encuestas abiertas. La última que cerró llegó al mínimo de respuestas: sus resultados están listos.'],
    'not reached, none open' => [0, false, 'not_applicable', 'No tienes aplicaciones de encuestas abiertas. La última que cerró no llegó al mínimo de respuestas: sus resultados no se muestran.'],
    'reached, one open' => [1, true, 'in_progress', 'Tienes 1 aplicación abierta: han contestado 0 personas. La última que cerró llegó al mínimo de respuestas: sus resultados están listos.'],
]);

it('offers the overview to a company that has only the surveys module', function (): void {
    $tenant = Tenant::factory()->create();
    resolve(CompanyModules::class)->syncPlan($tenant->id, ['nom035'], CarbonImmutable::now(config('app.display_timezone')));
    resolve(RevokeModule::class)->handle($tenant, 'nom035', 'Prueba', superadmin());
    grantSurveys($tenant);
    $scope = assistantScopeIn($tenant->refresh());

    expect(array_map(fn ($tool): string => $tool::class, resolve(ToolRegistry::class)->for($scope)))->toContain(GetComplianceOverview::class);
});
