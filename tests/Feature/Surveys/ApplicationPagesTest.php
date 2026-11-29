<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Surveys\Models\Survey;
use App\Modules\Surveys\Models\SurveyVersion;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * The pages of one application of a survey: the form of a new one and the page of one already made. Counts and states,
 * never an answer nor who gave it.
 */

/** A survey of `$tenant` made by `$creator`, with its version 1 holding `$definition`. */
function applicationSurvey(Tenant $tenant, User $creator, array $attributes = [], ?array $definition = null): Survey
{
    $survey = Survey::factory()->create(['tenant_id' => $tenant->id, 'owner_user_id' => $creator->id, 'name' => 'Satisfacción de capacitación', ...$attributes]);
    SurveyVersion::factory()->create(['tenant_id' => $tenant->id, 'survey_id' => $survey->id, 'definition' => $definition ?? validSurveyDefinition('required-field')]);

    return $survey;
}

beforeEach(function (): void {
    $this->tenant = surveysCompany();
    workIn($this->tenant);
    $this->hr = memberOf($this->tenant, TenantRole::Hr);
    $this->travelTo(CarbonImmutable::parse('2026-12-03 15:00', 'America/Mexico_City'));
});

describe('the form of a new application', function (): void {
    it('offers the fields of the latest version, the required ones marked, and the minimums it will keep', function (): void {
        $survey = applicationSurvey($this->tenant, $this->hr);
        $survey->versions()->create(['tenant_id' => $this->tenant->id, 'number' => 2, 'definition' => validSurveyDefinition('required-field')]);

        $this->actingAs($this->hr)->get(route('tenant.surveys.applications.create', [$this->tenant, $survey->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('surveys/new-application')
                ->where('survey', ['id' => $survey->id, 'name' => 'Satisfacción de capacitación', 'mode' => 'anonymous'])
                ->where('version', 2)
                ->where('fields', [
                    ['key' => 'f_course01', 'label' => 'Curso', 'required' => true],
                    ['key' => 'f_teacher1', 'label' => 'Instructor', 'required' => false],
                ])
                ->where('today', '2026-12-03')
                ->where('minGroup', 5)
                ->where('minRecommend', 30)
                ->where('minComments', 10));
    });

    it('is only for whoever manages the survey: 403 to who only sees it, 404 to who does not', function (): void {
        $survey = applicationSurvey($this->tenant, $this->hr);
        $viewer = memberOf($this->tenant, TenantRole::Viewer);
        App\Modules\Surveys\Models\SurveyShare::factory()->create(['tenant_id' => $this->tenant->id, 'survey_id' => $survey->id, 'user_id' => $viewer->id]);

        $this->actingAs($viewer)->get(route('tenant.surveys.applications.create', [$this->tenant, $survey->id]))->assertForbidden();
        $this->actingAs(memberOf($this->tenant, TenantRole::Hr))->get(route('tenant.surveys.applications.create', [$this->tenant, $survey->id]))->assertNotFound();
    });

    it('answers 404 for a survey of another company', function (): void {
        $other = surveysCompany();
        workIn($other);
        $theirs = applicationSurvey($other, memberOf($other, TenantRole::Hr));
        workIn($this->tenant);

        $this->actingAs(ownerOf($this->tenant))->get(route('tenant.surveys.applications.create', [$this->tenant, $theirs->id]))->assertNotFound();
    });
});
