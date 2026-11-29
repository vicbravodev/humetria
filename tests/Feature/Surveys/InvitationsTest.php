<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Organization\Models\Area;
use App\Modules\Organization\Models\Employee;
use App\Modules\Surveys\Actions\LaunchApplication;
use App\Modules\Surveys\Enums\ApplicationStatus;
use App\Modules\Surveys\Enums\SurveyMode;
use App\Modules\Surveys\Exceptions\ApplicationCannotLaunch;
use App\Modules\Surveys\Models\Application;
use App\Modules\Surveys\Models\Invitation;
use App\Modules\Surveys\Models\Survey;
use App\Modules\Surveys\Models\SurveyVersion;
use App\Modules\Surveys\Support\ApplicationAudience;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Bus;

mutates(LaunchApplication::class, ApplicationAudience::class, ApplicationCannotLaunch::class);

/*
 * An application by roster invites the active people of its audience: the whole company, or its work centers and areas
 * (a person must be in one of the centers and one of the areas). Each invitation keeps, from the launch on, the coarse
 * group the person was invited in. An anonymous one with fewer people than its minimum per group never launches.
 */

/** A survey of `$tenant` in `$mode`, made by `$creator`, with a draft version holding a valid definition. */
function invitationsSurvey(Tenant $tenant, User $creator, SurveyMode $mode = SurveyMode::Anonymous): Survey
{
    $survey = Survey::factory()->create(['tenant_id' => $tenant->id, 'owner_user_id' => $creator->id, 'mode' => $mode]);
    SurveyVersion::factory()->create(['tenant_id' => $tenant->id, 'survey_id' => $survey->id, 'definition' => validSurveyDefinition()]);

    return $survey;
}

/**
 * A draft by roster of `$survey`, from today (2027-03-01 in Mexico) to a week later, to the whole company unless `$overrides` say.
 *
 * @param  array<string, mixed>  $overrides
 */
function rosterApplication(Survey $survey, array $overrides = []): Application
{
    return Application::factory()->roster()->create([
        'tenant_id' => $survey->tenant_id,
        'survey_id' => $survey->id,
        'version_id' => $survey->versions()->orderByDesc('number')->firstOrFail()->id,
        'opens_on' => '2027-03-01',
        'closes_on' => '2027-03-08',
        'field_values' => ['f_course01' => 'Seguridad en almacén'],
        'audience' => ['work_center_ids' => [], 'area_ids' => []],
        ...$overrides,
    ]);
}

/**
 * `$count` active people of `$tenant` in `$center` and `$area`.
 *
 * @param  array<string, mixed>  $attributes
 * @return Illuminate\Support\Collection<int, Employee>
 */
function invitedPeople(Tenant $tenant, WorkCenter $center, Area $area, int $count, array $attributes = []): Illuminate\Support\Collection
{
    return Employee::factory()->count($count)->create(['tenant_id' => $tenant->id, 'work_center_id' => $center->id, 'area_id' => $area->id, ...$attributes]);
}

beforeEach(function (): void {
    // 03:00 UTC of the 2nd is still the 1st in Mexico: «today» is 2027-03-01 everywhere below unless a test travels.
    $this->travelTo(CarbonImmutable::parse('2027-03-02 03:00:00', 'UTC'));
    $this->tenant = surveysCompany();
    $this->owner = ownerOf($this->tenant);
    workIn($this->tenant);
    $this->plant = WorkCenter::factory()->for($this->tenant)->create();
    $this->area = Area::factory()->create(['tenant_id' => $this->tenant->id]);
    $this->survey = invitationsSurvey($this->tenant, $this->owner);
});

describe('launching by roster', function (): void {
    it('invites every active person of the company, once, keeping the group each was invited in', function (): void {
        $office = WorkCenter::factory()->for($this->tenant)->create();
        $sales = Area::factory()->create(['tenant_id' => $this->tenant->id]);
        $veteran = invitedPeople($this->tenant, $this->plant, $this->area, 1, ['hired_on' => '2024-01-10', 'seniority_on' => '2018-03-01'])->sole();
        $newcomer = invitedPeople($this->tenant, $office, $sales, 1, ['hired_on' => '2026-03-02'])->sole();
        $undated = invitedPeople($this->tenant, $this->plant, $sales, 1, ['hired_on' => null])->sole();
        invitedPeople($this->tenant, $this->plant, $this->area, 3);
        Employee::factory()->deactivated()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id, 'area_id' => $this->area->id]);
        Employee::factory()->create();
        $application = rosterApplication($this->survey, ['opens_on' => '2027-03-02']);

        $this->actingAs($this->owner)->postJson(route('tenant.surveys.applications.launch', [$this->tenant, $this->survey, $application]))->assertRedirect();

        expect($application->refresh()->status)->toBe(ApplicationStatus::Scheduled)
            ->and(Invitation::query()->where('application_id', $application->id)->count())->toBe(6);
        $of = fn (Employee $person): Invitation => Invitation::query()->where('employee_id', $person->id)->sole();
        // The seniority the company recognizes (nine years) comes before the hire date (three).
        expect($of($veteran)->only(['work_center_id', 'area_id', 'tenure_band']))->toBe(['work_center_id' => $this->plant->id, 'area_id' => $this->area->id, 'tenure_band' => '6plus'])
            // A year tomorrow: under one in Mexico, where it is still the 1st, though UTC is on the 2nd.
            ->and($of($newcomer)->only(['work_center_id', 'area_id', 'tenure_band']))->toBe(['work_center_id' => $office->id, 'area_id' => $sales->id, 'tenure_band' => 'lt1'])
            ->and($of($undated)->tenure_band)->toBeNull();
        expect(Invitation::query()->get()->every(fn (Invitation $invitation): bool => $invitation->tenant_id === $this->tenant->id
            && $invitation->token_hash === null && $invitation->invitation_status === null && $invitation->invited_at === null
            && ! $invitation->answered && ! $invitation->cancelled))->toBeTrue();
    });

    it('invites only who is in one of its work centers and one of its areas', function (): void {
        $office = WorkCenter::factory()->for($this->tenant)->create();
        $store = WorkCenter::factory()->for($this->tenant)->create();
        $sales = Area::factory()->create(['tenant_id' => $this->tenant->id]);
        $plantArea = invitedPeople($this->tenant, $this->plant, $this->area, 2);
        $plantSales = invitedPeople($this->tenant, $this->plant, $sales, 2);
        $officeArea = invitedPeople($this->tenant, $office, $this->area, 2);
        $storeArea = invitedPeople($this->tenant, $store, $this->area, 2);
        $invited = fn (array $audience): array => (function () use ($audience): array {
            Invitation::query()->delete();
            $application = rosterApplication($this->survey, ['opens_on' => '2027-03-02', 'audience' => $audience]);
            // The minimum is not what this test is about.
            $this->survey->update(['mode' => SurveyMode::Identified]);
            resolve(LaunchApplication::class)->handle($application);

            return Invitation::query()->where('application_id', $application->id)->pluck('employee_id')->sort()->values()->all();
        })();
        $ids = fn (Illuminate\Support\Collection ...$groups): array => collect($groups)->flatten()->pluck('id')->sort()->values()->all();

        expect($invited(['work_center_ids' => [$this->plant->id, $office->id], 'area_ids' => []]))->toBe($ids($plantArea, $plantSales, $officeArea))
            ->and($invited(['work_center_ids' => [], 'area_ids' => [$sales->id]]))->toBe($ids($plantSales))
            ->and($invited(['work_center_ids' => [$this->plant->id, $store->id], 'area_ids' => [$this->area->id]]))->toBe($ids($plantArea, $storeArea));
    });

    it('launches an anonymous one with exactly as many people as its minimum per group', function (): void {
        invitedPeople($this->tenant, $this->plant, $this->area, 5);
        $application = rosterApplication($this->survey);

        $this->actingAs($this->owner)->postJson(route('tenant.surveys.applications.launch', [$this->tenant, $this->survey, $application]))->assertRedirect();

        expect($application->refresh()->status)->toBe(ApplicationStatus::Open)
            ->and($application->min_group)->toBe(5);
    });

    it('refuses an anonymous one with one person fewer than its minimum, and leaves everything as it was', function (): void {
        invitedPeople($this->tenant, $this->plant, $this->area, 4);
        // Who left is not in the audience, though they are on file.
        Employee::factory()->deactivated()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id, 'area_id' => $this->area->id]);
        $application = rosterApplication($this->survey);

        $this->actingAs($this->owner)
            ->postJson(route('tenant.surveys.applications.launch', [$this->tenant, $this->survey, $application]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['audience' => 'La audiencia tiene 4 personas activas y esta encuesta anónima necesita al menos 5 para lanzarse.']);

        $application->refresh();
        expect($application->status)->toBe(ApplicationStatus::Draft)
            ->and($application->min_group)->toBeNull()
            ->and($application->version->frozen_at)->toBeNull()
            ->and($this->survey->refresh()->mode_locked_at)->toBeNull()
            ->and(Invitation::query()->count())->toBe(0);
    });

    it('says one person in the singular', function (): void {
        invitedPeople($this->tenant, $this->plant, $this->area, 1);

        expect(fn () => resolve(LaunchApplication::class)->handle(rosterApplication($this->survey)))
            ->toThrow(ApplicationCannotLaunch::class, 'La audiencia tiene 1 persona activa y esta encuesta anónima necesita al menos 5 para lanzarse.');
    });

    it('counts against the minimum of the company at launch', function (): void {
        resolve(App\Modules\Tenancy\Actions\SetGroupMinimum::class)->handle($this->tenant, 3);
        invitedPeople($this->tenant, $this->plant, $this->area, 3);

        expect(resolve(LaunchApplication::class)->handle(rosterApplication($this->survey))->min_group)->toBe(3);
    });

    it('launches an identified one with fewer people than the minimum, but not with nobody', function (): void {
        $this->survey->update(['mode' => SurveyMode::Identified]);
        $empty = rosterApplication($this->survey);

        expect(fn () => resolve(LaunchApplication::class)->handle($empty))->toThrow(ApplicationCannotLaunch::class, ApplicationCannotLaunch::NO_PEOPLE)
            ->and($empty->refresh()->status)->toBe(ApplicationStatus::Draft);

        invitedPeople($this->tenant, $this->plant, $this->area, 1);
        resolve(LaunchApplication::class)->handle($empty);

        expect($empty->refresh()->status)->toBe(ApplicationStatus::Open)
            ->and(Invitation::query()->count())->toBe(1);
    });

    it('refuses an anonymous one with nobody in it as having nobody', function (): void {
        expect(fn () => resolve(LaunchApplication::class)->handle(rosterApplication($this->survey, ['audience' => ['work_center_ids' => [$this->plant->id], 'area_ids' => []]])))
            ->toThrow(ApplicationCannotLaunch::class, ApplicationCannotLaunch::NO_PEOPLE);
    });

    it('invites nobody by an open link', function (): void {
        invitedPeople($this->tenant, $this->plant, $this->area, 6);
        Bus::fake();
        $application = Application::factory()->openLink()->create([
            'tenant_id' => $this->tenant->id,
            'survey_id' => $this->survey->id,
            'version_id' => $this->survey->versions()->sole()->id,
            'opens_on' => '2027-03-01',
            'closes_on' => '2027-03-08',
            'field_values' => ['f_course01' => 'Seguridad en almacén'],
        ]);

        resolve(LaunchApplication::class)->handle($application);

        expect($application->refresh()->status)->toBe(ApplicationStatus::Open)
            ->and(Invitation::query()->count())->toBe(0);
        Bus::assertNothingBatched();
    });
});
