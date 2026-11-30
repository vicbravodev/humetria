<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Surveys\Contracts\SurveysStanding;
use App\Modules\Surveys\Enums\ApplicationStatus;
use App\Modules\Surveys\Enums\SurveyMode;
use App\Modules\Surveys\Models\AnonymousResponse;
use App\Modules\Surveys\Models\Application;
use App\Modules\Surveys\Models\IdentifiedResponse;
use App\Modules\Surveys\Models\Invitation;
use App\Modules\Surveys\Models\Survey;
use App\Modules\Surveys\Models\SurveyShare;
use App\Modules\Surveys\Models\SurveyVersion;
use App\Modules\Surveys\Support\SurveysStandingReader;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use Carbon\CarbonImmutable;

mutates(SurveysStandingReader::class);

/*
 * What Humi tells of the surveys: counts and states over the surveys the person asking may see (SurveyAccess), never a
 * name, a question, an answer nor a person.
 */
beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2027-03-02 18:00:00', 'UTC'));
    $this->tenant = surveysCompany();
    workIn($this->tenant);
    $this->hr = memberOf($this->tenant, TenantRole::Hr);
});

/** A survey of the company made by `$creator`, with its version frozen. */
function standingSurvey(User $creator, SurveyMode $mode = SurveyMode::Anonymous, ?Tenant $tenant = null): Survey
{
    $tenant ??= test()->tenant;
    $survey = Survey::factory()->create(['tenant_id' => $tenant->id, 'owner_user_id' => $creator->id, 'mode' => $mode, 'name' => 'ZZ-Encuesta', 'mode_locked_at' => now()]);
    SurveyVersion::factory()->frozen()->create(['tenant_id' => $tenant->id, 'survey_id' => $survey->id]);

    return $survey;
}

/** An application of `$survey`, open from 2027-03-01 to `$closesOn` unless `$overrides` say otherwise. */
function standingApplication(Survey $survey, string $closesOn = '2027-03-08', array $overrides = []): Application
{
    return Application::factory()->open()->create([
        'tenant_id' => $survey->tenant_id,
        'survey_id' => $survey->id,
        'version_id' => $survey->versions()->sole()->id,
        'name' => 'ZZ-Aplicación',
        'opens_on' => '2027-03-01',
        'closes_on' => $closesOn,
        ...$overrides,
    ]);
}

/** `$answered` invited people who answered and `$waiting` who have not, plus one whose invitation was cancelled. */
function standingInvitations(Application $application, int $answered, int $waiting): void
{
    Invitation::factory()->count($answered)->answered()->create(['tenant_id' => $application->tenant_id, 'application_id' => $application->id]);
    Invitation::factory()->count($waiting)->create(['tenant_id' => $application->tenant_id, 'application_id' => $application->id]);
    Invitation::factory()->cancelled()->create(['tenant_id' => $application->tenant_id, 'application_id' => $application->id]);
}

function standingFor(User $user): App\Modules\Surveys\Data\SurveysSummary
{
    return resolve(SurveysStanding::class)->for($user->id);
}

it('gives zeros to a viewer with no survey shared, while the company has open ones', function (): void {
    standingInvitations(standingApplication(standingSurvey($this->hr)), 3, 2);

    expect(standingFor(memberOf($this->tenant, TenantRole::Viewer)))->toEqual(new App\Modules\Surveys\Data\SurveysSummary(0, null, 0, 0, null));
});

it('gives zeros for someone who is not a person of the platform', function (): void {
    standingInvitations(standingApplication(standingSurvey($this->hr)), 3, 2);

    expect(resolve(SurveysStanding::class)->for(999_999))->toEqual(new App\Modules\Surveys\Data\SurveysSummary(0, null, 0, 0, null));
});

it('counts for the owner every open application of the company, when the next closes, who was invited and who answered', function (): void {
    $owner = ownerOf($this->tenant);
    standingInvitations(standingApplication(standingSurvey($this->hr), '2027-03-10'), 3, 2);
    standingInvitations(standingApplication(standingSurvey($owner), '2027-03-05'), 1, 4);
    standingApplication(standingSurvey($this->hr), overrides: ['status' => ApplicationStatus::Scheduled, 'opens_on' => '2027-03-04']);
    $other = surveysCompany();
    workIn($other);
    standingInvitations(standingApplication(standingSurvey(ownerOf($other), tenant: $other)), 7, 7);
    workIn($this->tenant);

    $summary = standingFor($owner);

    expect($summary->openApplications)->toBe(2)
        ->and($summary->nextClosesOn?->toDateString())->toBe('2027-03-05')
        ->and($summary->invited)->toBe(10)
        ->and($summary->answered)->toBe(4)
        ->and($summary->lastClosedReachedMinimum)->toBeNull();
});

it('counts for whoever does not see every survey only the ones they made and the ones shared with them', function (): void {
    $viewer = memberOf($this->tenant, TenantRole::Viewer);
    $owner = ownerOf($this->tenant);
    standingInvitations(standingApplication(standingSurvey($this->hr)), 2, 1);
    $shared = standingSurvey($owner);
    SurveyShare::factory()->create(['tenant_id' => $this->tenant->id, 'survey_id' => $shared->id, 'user_id' => $viewer->id]);
    standingInvitations(standingApplication($shared), 1, 1);
    standingInvitations(standingApplication(standingSurvey($owner)), 5, 5);

    expect(standingFor($this->hr))->toMatchObject(['openApplications' => 1, 'invited' => 3, 'answered' => 2])
        ->and(standingFor($viewer))->toMatchObject(['openApplications' => 1, 'invited' => 2, 'answered' => 1]);
});

it('counts the answers of an open link, and leaves out who was invited when an open link is among the open: there is no whole to count against', function (): void {
    $link = standingApplication(standingSurvey($this->hr), overrides: ['entry' => 'open_link']);
    AnonymousResponse::factory()->count(3)->create(['tenant_id' => $this->tenant->id, 'application_id' => $link->id]);
    $named = standingApplication(standingSurvey($this->hr, SurveyMode::Identified), overrides: ['entry' => 'open_link']);
    IdentifiedResponse::factory()->count(2)->create(['tenant_id' => $this->tenant->id, 'application_id' => $named->id]);
    standingInvitations(standingApplication(standingSurvey($this->hr)), 4, 6);

    expect(standingFor($this->hr))->toMatchObject(['openApplications' => 3, 'invited' => 0, 'answered' => 9]);
});

it('tells whether the last application that closed reached its minimum of answers', function (SurveyMode $mode, int $minimum, int $answers, bool $reached): void {
    $earlier = standingApplication(standingSurvey($this->hr), overrides: ['status' => ApplicationStatus::Closed, 'min_group' => 1]);
    standingInvitations($earlier, 1, 0);
    $earlier->forceFill(['updated_at' => now()->subDay()])->save();
    standingInvitations(standingApplication(standingSurvey($this->hr, $mode), overrides: ['status' => ApplicationStatus::Closed, 'min_group' => $minimum]), $answers, 3);

    expect(standingFor($this->hr)->lastClosedReachedMinimum)->toBe($reached);
})->with([
    'anonymous, exactly the minimum' => [SurveyMode::Anonymous, 5, 5, true],
    'anonymous, one under it' => [SurveyMode::Anonymous, 5, 4, false],
    'identified, one answer: shown with no minimum' => [SurveyMode::Identified, 5, 1, true],
    'identified, nobody answered' => [SurveyMode::Identified, 5, 0, false],
]);

it('counts the answers of the last closed by open link too', function (): void {
    $link = standingApplication(standingSurvey($this->hr), overrides: ['entry' => 'open_link', 'status' => ApplicationStatus::Closed, 'min_group' => 3]);
    AnonymousResponse::factory()->count(3)->create(['tenant_id' => $this->tenant->id, 'application_id' => $link->id]);

    expect(standingFor($this->hr)->lastClosedReachedMinimum)->toBeTrue();
});

it('brings no text: only counts, a day and a yes or no', function (): void {
    standingInvitations(standingApplication(standingSurvey($this->hr)), 2, 1);
    standingInvitations(standingApplication(standingSurvey($this->hr), overrides: ['status' => ApplicationStatus::Closed]), 5, 0);

    $summary = standingFor($this->hr);

    expect(array_filter(get_object_vars($summary), fn (mixed $value): bool => is_string($value) || is_array($value) || (is_object($value) && ! $value instanceof CarbonImmutable)))->toBe([])
        ->and(json_encode($summary, JSON_THROW_ON_ERROR))->not->toContain('ZZ-');
});
