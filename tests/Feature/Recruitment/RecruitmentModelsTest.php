<?php

declare(strict_types=1);

use App\Modules\Organization\Models\Employee;
use App\Modules\Recruitment\Enums\StageType;
use App\Modules\Recruitment\Models\Application;
use App\Modules\Recruitment\Models\Candidate;
use App\Modules\Recruitment\Models\StageTransition;
use App\Modules\Tenancy\Models\Tenant;
use Carbon\CarbonImmutable;
use Database\Factories\Recruitment\ApplicationFactory;
use Database\Factories\Recruitment\CandidateFactory;
use Database\Factories\Recruitment\PipelineStageFactory;
use Database\Factories\Recruitment\StageTransitionFactory;
use Database\Factories\Recruitment\VacancyFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

beforeEach(function (): void {
    $this->a = Tenant::factory()->create();
    $this->b = Tenant::factory()->create();
});

/** @return list<class-string<Model>> the models of Recruitment (read from disk: a dataset is built before the app boots) */
function recruitmentModels(): array
{
    return array_map(fn (string $file): string => 'App\\Modules\\Recruitment\\Models\\'.basename($file, '.php'), glob(dirname(__DIR__, 3).'/app/Modules/Recruitment/Models/*.php') ?: []);
}

it('never lets one company read the records of another', function (string $model): void {
    $model::factory()->create(['tenant_id' => $this->b->id]);

    workIn($this->a);
    expect($model::query()->count())->toBe(0);

    workIn($this->b);
    expect($model::query()->count())->toBeGreaterThan(0);
})->with(recruitmentModels());

it('keeps the history of a stage: stage_transitions rejects delete and any update except nulling application_id', function (): void {
    $transition = StageTransitionFactory::new()->createOne(['tenant_id' => $this->a->id]);
    $other = ApplicationFactory::new()->createOne(['tenant_id' => $this->a->id, 'vacancy_id' => $transition->vacancy_id]);
    $table = fn () => DB::table('stage_transitions')->where('id', $transition->id);

    expect(fn () => DB::transaction(fn () => $table()->delete()))->toThrow(QueryException::class, 'stage_transitions is append-only')
        ->and(fn () => DB::transaction(fn () => $table()->update(['to_type' => StageType::Hired->value])))->toThrow(QueryException::class, 'stage_transitions is append-only')
        ->and(fn () => DB::transaction(fn () => $table()->update(['event' => 'rejected'])))->toThrow(QueryException::class, 'stage_transitions is append-only')
        ->and(fn () => DB::transaction(fn () => $table()->update(['to_stage_id' => null])))->toThrow(QueryException::class, 'stage_transitions is append-only')
        ->and(fn () => DB::transaction(fn () => $table()->update(['application_id' => $other->id])))->toThrow(QueryException::class, 'stage_transitions is append-only')
        ->and(fn () => DB::transaction(fn () => $table()->update(['application_id' => null, 'actor_key' => 'user:1'])))->toThrow(QueryException::class, 'stage_transitions is append-only')
        ->and(fn () => DB::transaction(fn () => DB::statement('TRUNCATE stage_transitions')))->toThrow(QueryException::class, 'stage_transitions is append-only');

    expect($table()->update(['application_id' => null]))->toBe(1)
        ->and($table()->value('application_id'))->toBeNull();
});

it('keeps the transitions of a deleted application, with application_id null', function (): void {
    $application = ApplicationFactory::new()->createOne(['tenant_id' => $this->a->id]);
    StageTransitionFactory::new()->count(2)->create(['tenant_id' => $this->a->id, 'vacancy_id' => $application->vacancy_id, 'application_id' => $application->id]);

    workIn($this->a);
    $application->delete();

    expect(StageTransition::query()->where('vacancy_id', $application->vacancy_id)->count())->toBe(2)
        ->and(StageTransition::query()->whereNotNull('application_id')->count())->toBe(0)
        ->and(StageTransition::query()->pluck('tenant_id')->unique()->all())->toBe([$this->a->id]);
});

it('stamps each transition with its application, its day of application and whether it was internal, which outlive it', function (): void {
    $employee = Employee::factory()->create(['tenant_id' => $this->a->id]);
    $external = ApplicationFactory::new()->createOne(['tenant_id' => $this->a->id, 'applied_at' => '2026-09-10 18:00:00']);
    $internal = ApplicationFactory::new()->createOne(['tenant_id' => $this->a->id, 'employee_id' => $employee->id, 'applied_at' => '2026-09-12 18:00:00']);
    $outside = StageTransitionFactory::new()->createOne(['tenant_id' => $this->a->id, 'vacancy_id' => $external->vacancy_id, 'application_id' => $external->id]);
    $inside = StageTransitionFactory::new()->createOne(['tenant_id' => $this->a->id, 'vacancy_id' => $internal->vacancy_id, 'application_id' => $internal->id]);

    workIn($this->a);
    $external->delete();
    $row = fn (StageTransition $transition): array => (array) DB::table('stage_transitions')->where('id', $transition->id)->first(['application_id', 'application_ref', 'applied_at', 'internal']);

    expect($row($outside))->toMatchArray(['application_id' => null, 'application_ref' => $external->id, 'internal' => false])
        ->and(CarbonImmutable::parse($row($outside)['applied_at'])->toIso8601String())->toBe('2026-09-10T18:00:00+00:00')
        ->and($row($inside))->toMatchArray(['application_id' => $internal->id, 'application_ref' => $internal->id, 'internal' => true])
        ->and($outside->refresh()->application_ref)->toBe($external->id)
        ->and($inside->refresh()->internal)->toBeTrue()
        ->and($inside->applied_at->toIso8601String())->toBe('2026-09-12T18:00:00+00:00');

    // Frozen like the rest of the row.
    $table = DB::table('stage_transitions')->where('id', $inside->id);
    expect(fn () => DB::transaction(fn () => (clone $table)->update(['application_ref' => $external->id])))->toThrow(QueryException::class, 'stage_transitions is append-only')
        ->and(fn () => DB::transaction(fn () => (clone $table)->update(['internal' => false])))->toThrow(QueryException::class, 'stage_transitions is append-only')
        ->and(fn () => DB::transaction(fn () => (clone $table)->update(['applied_at' => now()])))->toThrow(QueryException::class, 'stage_transitions is append-only');
});

it('keeps a candidate email unique per company, whatever its case, and stores it lowercased', function (): void {
    $candidate = CandidateFactory::new()->createOne(['tenant_id' => $this->a->id, 'email' => 'Ana.Lopez@Correo.MX']);
    $row = ['name' => 'Otra Ana', 'created_at' => now(), 'updated_at' => now()];

    expect($candidate->email)->toBe('ana.lopez@correo.mx')
        ->and(fn () => DB::transaction(fn () => DB::table('candidates')->insert([...$row, 'id' => Str::uuid()->toString(), 'tenant_id' => $this->a->id, 'email' => 'ANA.LOPEZ@correo.mx'])))->toThrow(QueryException::class, 'candidates_tenant_email_unique');

    DB::table('candidates')->insert([...$row, 'id' => Str::uuid()->toString(), 'tenant_id' => $this->b->id, 'email' => 'ana.lopez@correo.mx']);
    expect(Candidate::query()->withoutGlobalScopes()->where('email', 'ana.lopez@correo.mx')->count())->toBe(2);
});

it('takes one application per candidate and vacancy', function (): void {
    $application = ApplicationFactory::new()->createOne(['tenant_id' => $this->a->id]);
    $again = fn () => ApplicationFactory::new()->createOne(['tenant_id' => $this->a->id, 'candidate_id' => $application->candidate_id, 'vacancy_id' => $application->vacancy_id]);

    expect(fn () => DB::transaction($again))->toThrow(QueryException::class, 'applications_candidate_vacancy_unique');

    ApplicationFactory::new()->createOne(['tenant_id' => $this->a->id, 'candidate_id' => $application->candidate_id]);
    workIn($this->a);
    expect(Application::query()->where('candidate_id', $application->candidate_id)->count())->toBe(2);
});

it('gives every pipeline exactly one applied and one hired stage, owned by a template or by a vacancy', function (): void {
    $vacancy = VacancyFactory::new()->createOne(['tenant_id' => $this->a->id]);
    $stage = fn (array $attributes) => fn () => DB::transaction(fn () => PipelineStageFactory::new()->createOne(['tenant_id' => $this->a->id, 'vacancy_id' => $vacancy->id, 'pipeline_template_id' => null, ...$attributes]));

    $stage(['type' => StageType::Applied])();
    $stage(['type' => StageType::Hired])();
    $stage(['type' => StageType::Interview])();

    expect($stage(['type' => StageType::Applied]))->toThrow(QueryException::class, 'pipeline_stages_one_applied_per_vacancy')
        ->and($stage(['type' => StageType::Hired]))->toThrow(QueryException::class, 'pipeline_stages_one_hired_per_vacancy')
        ->and($stage(['vacancy_id' => null]))->toThrow(QueryException::class, 'pipeline_stages_one_owner');
});

it('refuses a value outside its enum in every enum column', function (string $table, string $column): void {
    $factory = 'Database\\Factories\\Recruitment\\'.Str::studly(Str::singular($table === 'job_criteria' ? 'job_criterion' : $table)).'Factory';
    $row = $factory::new()->createOne(['tenant_id' => $this->a->id]);

    expect(fn () => DB::transaction(fn () => DB::table($table)->where('id', $row->getKey())->update([$column => 'nope'])))->toThrow(QueryException::class, 'check');
})->with([
    ['vacancies', 'status'], ['vacancies', 'origin'], ['vacancies', 'audience'], ['vacancies', 'work_mode'], ['vacancies', 'employment_type'],
    ['pipeline_stages', 'type'], ['applications', 'disposition'], ['offers', 'status'], ['requisitions', 'status'], ['job_criteria', 'kind'],
    ['candidate_consents', 'purpose'], ['data_requests', 'type'], ['vacancy_questions', 'type'], ['scorecards', 'recommendation'],
]);
