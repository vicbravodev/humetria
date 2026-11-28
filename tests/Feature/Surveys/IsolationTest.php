<?php

declare(strict_types=1);

use App\Modules\Surveys\Models\AnonymousComment;
use App\Modules\Surveys\Models\AnonymousResponse;
use App\Modules\Surveys\Models\Application;
use App\Modules\Surveys\Models\IdentifiedResponse;
use App\Modules\Surveys\Models\Invitation;
use App\Modules\Surveys\Models\Survey;
use App\Modules\Surveys\Models\SurveyShare;
use App\Modules\Surveys\Models\SurveyVersion;
use App\Modules\Tenancy\Models\Tenant;
use Database\Factories\Organization\EmployeeFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;

it('does not let the company A read or find what the company B keeps of its surveys', function (string $class): void {
    $a = Tenant::factory()->create();
    $b = Tenant::factory()->create();
    workIn($b);
    /** @var Model $row */
    $row = $class::factory()->create(['tenant_id' => $b->id]);

    workIn($a);

    expect($class::query()->count())->toBe(0)
        ->and($class::query()->find($row->getKey()))->toBeNull();
})->with([
    Survey::class, SurveyVersion::class, SurveyShare::class, Application::class, Invitation::class,
    AnonymousResponse::class, AnonymousComment::class, IdentifiedResponse::class,
]);

it('refuses a row that points to something of another company (composite key)', function (Closure $row): void {
    $a = Tenant::factory()->create();
    $b = Tenant::factory()->create();
    workIn($a);

    expect(fn () => $row($a, $b))->toThrow(QueryException::class);
})->with([
    'a version of a survey of B' => fn (Tenant $a, Tenant $b) => SurveyVersion::factory()->create(['tenant_id' => $a->id, 'survey_id' => Survey::factory()->create(['tenant_id' => $b->id])->id]),
    'a share of a survey of B' => fn (Tenant $a, Tenant $b) => SurveyShare::factory()->create(['tenant_id' => $a->id, 'survey_id' => Survey::factory()->create(['tenant_id' => $b->id])->id]),
    'an application of a version of B' => function (Tenant $a, Tenant $b) {
        $version = SurveyVersion::factory()->create(['tenant_id' => $b->id]);

        return Application::factory()->create(['tenant_id' => $a->id, 'survey_id' => $version->survey_id, 'version_id' => $version->id]);
    },
    'an invitation of an application of B' => fn (Tenant $a, Tenant $b) => Invitation::factory()->create(['tenant_id' => $a->id, 'application_id' => Application::factory()->open()->create(['tenant_id' => $b->id])->id]),
    'an invitation of a person of B' => fn (Tenant $a, Tenant $b) => Invitation::factory()->create(['tenant_id' => $a->id, 'employee_id' => EmployeeFactory::new()->createOne(['tenant_id' => $b->id])->id]),
    'an anonymous response of an application of B' => fn (Tenant $a, Tenant $b) => AnonymousResponse::factory()->create(['tenant_id' => $a->id, 'application_id' => Application::factory()->open()->create(['tenant_id' => $b->id])->id]),
    'an anonymous comment of an application of B' => fn (Tenant $a, Tenant $b) => AnonymousComment::factory()->create(['tenant_id' => $a->id, 'application_id' => Application::factory()->open()->create(['tenant_id' => $b->id])->id]),
    'an identified response of a person of B' => fn (Tenant $a, Tenant $b) => IdentifiedResponse::factory()->create(['tenant_id' => $a->id, 'employee_id' => EmployeeFactory::new()->createOne(['tenant_id' => $b->id])->id]),
]);
