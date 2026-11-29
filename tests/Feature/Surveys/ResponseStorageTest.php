<?php

declare(strict_types=1);

use App\Modules\Surveys\Models\AnonymousComment;
use App\Modules\Surveys\Models\AnonymousResponse;
use App\Modules\Surveys\Models\Application;
use App\Modules\Surveys\Models\IdentifiedResponse;
use App\Modules\Tenancy\Models\Tenant;
use Database\Factories\Organization\EmployeeFactory;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/** @return list<string> */
function surveysStorageColumns(string $table): array
{
    return collect(DB::select('SELECT column_name FROM information_schema.columns WHERE table_name = ? ORDER BY column_name', [$table]))->pluck('column_name')->all();
}

/** @return list<string> */
function surveysStorageReferences(string $table): array
{
    return collect(DB::select(<<<'SQL'
        SELECT DISTINCT target.relname AS referenced FROM pg_constraint c
        JOIN pg_class source ON source.oid = c.conrelid JOIN pg_class target ON target.oid = c.confrelid
        WHERE source.relname = ? AND c.contype = 'f' ORDER BY referenced
    SQL, [$table]))->pluck('referenced')->all();
}

/** @return list<string> the columns of `$table` that hold a date or a time */
function surveysStorageTimedColumns(string $table): array
{
    return DB::table('information_schema.columns')->where('table_name', $table)
        ->where(fn ($query) => $query->where('data_type', 'like', 'timestamp%')->orWhere('data_type', 'like', 'time%')->orWhere('data_type', 'date'))
        ->orderBy('column_name')->pluck('column_name')->all();
}

/** An open application of `$tenant`, with the company as the current one. */
function surveysStorageApplication(Tenant $tenant): Application
{
    workIn($tenant);

    return Application::factory()->open()->create(['tenant_id' => $tenant->id]);
}

it('keeps in the anonymous response only the application, the coarse group and the answers: nothing toward the person, the invitation, the token or the device', function (): void {
    expect(surveysStorageColumns('survey_responses'))->toBe(['answers', 'application_id', 'area_id', 'id', 'tenant_id', 'tenure_band', 'work_center_id'])
        ->and(surveysStorageReferences('survey_responses'))->toBe(['areas', 'survey_applications', 'tenants', 'work_centers']);
});

it('keeps in the anonymous comment only the application, the question and the text: no group and no link to the response', function (): void {
    expect(surveysStorageColumns('survey_comments'))->toBe(['application_id', 'body', 'id', 'question_key', 'tenant_id'])
        ->and(surveysStorageReferences('survey_comments'))->toBe(['survey_applications', 'tenants']);
});

it('keeps in the invitation the link, the channel and the snapshot of the group, and only «answered» says someone answered', function (): void {
    expect(surveysStorageColumns('survey_invitations'))->toBe([
        'answered', 'application_id', 'area_id', 'cancelled', 'cancelled_by_close', 'employee_id', 'id', 'invitation_batch', 'invitation_status',
        'invited_at', 'invited_via', 'tenant_id', 'tenure_band', 'token_hash', 'token_version', 'work_center_id',
    ]);
});

it('has no date or time column in the anonymous tables, and in the invitations only when the link went out', function (): void {
    expect(surveysStorageTimedColumns('survey_responses'))->toBe([])
        ->and(surveysStorageTimedColumns('survey_comments'))->toBe([])
        ->and(surveysStorageTimedColumns('survey_invitations'))->toBe(['invited_at']);
});

it('gives each anonymous response and comment a random UUID v4, never one that orders by time', function (): void {
    $application = surveysStorageApplication(Tenant::factory()->create());
    $v4 = '/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/';

    AnonymousResponse::factory()->count(20)->for($application)->create(['tenant_id' => $application->tenant_id]);
    AnonymousComment::factory()->count(20)->for($application)->create(['tenant_id' => $application->tenant_id]);

    expect(AnonymousResponse::query()->pluck('id'))->toHaveCount(20)->each->toMatch($v4)
        ->and(AnonymousComment::query()->pluck('id'))->toHaveCount(20)->each->toMatch($v4);
});

it('stores the anonymous answers as given', function (): void {
    $application = surveysStorageApplication(Tenant::factory()->create());

    $response = AnonymousResponse::factory()->for($application)->create(['tenant_id' => $application->tenant_id, 'answers' => ['q_course' => 5, 'q_topics' => ['a', 'b'], 'q_skip' => null]]);

    expect($response->refresh()->answers)->toEqual(['q_course' => 5, 'q_topics' => ['a', 'b'], 'q_skip' => null]);
});

it('rejects an update, a delete and a truncate of the anonymous tables, even straight in SQL', function (string $table, string $statement): void {
    $application = surveysStorageApplication(Tenant::factory()->create());
    AnonymousResponse::factory()->for($application)->create(['tenant_id' => $application->tenant_id]);
    AnonymousComment::factory()->for($application)->create(['tenant_id' => $application->tenant_id]);

    expect(fn () => DB::statement(str_replace(':table', $table, $statement)))->toThrow(QueryException::class, "{$table} is insert-only");
})->with(['survey_responses', 'survey_comments'])->with(['UPDATE :table SET tenant_id = tenant_id', 'DELETE FROM :table', 'TRUNCATE :table']);

it('keeps an identified answer of a person of the roster, with the time it was sent', function (): void {
    $application = surveysStorageApplication(Tenant::factory()->create());
    $employee = EmployeeFactory::new()->createOne(['tenant_id' => $application->tenant_id]);

    $response = IdentifiedResponse::factory()->for($application)->create(['tenant_id' => $application->tenant_id, 'employee_id' => $employee->id, 'answers' => ['q_comment' => 'Muy claro']]);

    expect($response->refresh()->employee_id)->toBe($employee->id)
        ->and($response->respondent_name)->toBeNull()
        ->and($response->answers)->toBe(['q_comment' => 'Muy claro'])
        ->and($response->submitted_at)->not->toBeNull();
});

it('keeps an identified answer by the name the person wrote, when there is no roster', function (): void {
    $application = surveysStorageApplication(Tenant::factory()->create());

    $response = IdentifiedResponse::factory()->named('Ana López')->for($application)->create(['tenant_id' => $application->tenant_id]);

    expect($response->refresh()->employee_id)->toBeNull()->and($response->respondent_name)->toBe('Ana López');
});

it('demands exactly one of the person or the written name in an identified answer', function (?bool $employee, ?string $name): void {
    $application = surveysStorageApplication(Tenant::factory()->create());
    $employeeId = $employee === true ? EmployeeFactory::new()->createOne(['tenant_id' => $application->tenant_id])->id : null;

    expect(fn () => IdentifiedResponse::factory()->for($application)->create(['tenant_id' => $application->tenant_id, 'employee_id' => $employeeId, 'respondent_name' => $name]))
        ->toThrow(QueryException::class, 'survey_identified_responses_one_respondent');
})->with([
    'neither' => [false, null],
    'both' => [true, 'Ana López'],
    'a blank name' => [false, ''],
    'a name of only spaces' => [false, '   '],
]);

it('caps the written name at 120 characters', function (): void {
    $application = surveysStorageApplication(Tenant::factory()->create());

    IdentifiedResponse::factory()->named(str_repeat('a', 120))->for($application)->create(['tenant_id' => $application->tenant_id]);

    expect(fn () => IdentifiedResponse::factory()->named(str_repeat('a', 121))->for($application)->create(['tenant_id' => $application->tenant_id]))
        ->toThrow(QueryException::class, 'value too long for type character varying(120)');
});

it('keeps one identified answer per person and application, while two people may write the same name', function (): void {
    $application = surveysStorageApplication(Tenant::factory()->create());
    $employee = EmployeeFactory::new()->createOne(['tenant_id' => $application->tenant_id]);
    IdentifiedResponse::factory()->for($application)->create(['tenant_id' => $application->tenant_id, 'employee_id' => $employee->id]);
    IdentifiedResponse::factory()->named('Ana López')->count(2)->for($application)->create(['tenant_id' => $application->tenant_id]);

    $other = Application::factory()->open()->create(['tenant_id' => $application->tenant_id]);
    IdentifiedResponse::factory()->for($other)->create(['tenant_id' => $application->tenant_id, 'employee_id' => $employee->id]);

    expect(IdentifiedResponse::query()->count())->toBe(4)
        ->and(fn () => IdentifiedResponse::factory()->for($application)->create(['tenant_id' => $application->tenant_id, 'employee_id' => $employee->id]))
        ->toThrow(QueryException::class, 'survey_identified_responses_one_per_person');
});
