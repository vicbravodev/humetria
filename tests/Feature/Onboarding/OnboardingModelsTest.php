<?php

declare(strict_types=1);

use App\Modules\Onboarding\Models\EmploymentContract;
use App\Modules\Tenancy\Models\Tenant;
use Database\Factories\Onboarding\DocumentRequirementFactory;
use Database\Factories\Onboarding\EmploymentContractFactory;
use Database\Factories\Onboarding\OnboardingDocumentFactory;
use Database\Factories\Onboarding\OnboardingFileFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

beforeEach(function (): void {
    $this->a = Tenant::factory()->create();
    $this->b = Tenant::factory()->create();
});

/** @return list<class-string<Model>> the models of Onboarding (read from disk: a dataset is built before the app boots) */
function onboardingModels(): array
{
    return array_map(fn (string $file): string => 'App\\Modules\\Onboarding\\Models\\'.basename($file, '.php'), glob(dirname(__DIR__, 3).'/app/Modules/Onboarding/Models/*.php') ?: []);
}

it('never lets one company read the records of another', function (string $model): void {
    $model::factory()->create(['tenant_id' => $this->b->id]);

    workIn($this->a);
    expect($model::query()->count())->toBe(0);

    workIn($this->b);
    expect($model::query()->count())->toBeGreaterThan(0);
})->with(onboardingModels());

it('keeps one file in progress per person, and lets a rehire open another once the last is complete', function (): void {
    $file = OnboardingFileFactory::new()->createOne(['tenant_id' => $this->a->id]);
    $again = fn () => OnboardingFileFactory::new()->createOne(['tenant_id' => $this->a->id, 'employee_id' => $file->employee_id]);

    expect(fn () => DB::transaction($again))->toThrow(QueryException::class, 'onboarding_files_one_open');

    DB::table('onboarding_files')->where('id', $file->id)->update(['status' => 'complete', 'completed_at' => now()]);

    expect($again()->employee_id)->toBe($file->employee_id);
});

it('checks the states of a file and of a document, and that a rejection has its reason', function (): void {
    $file = OnboardingFileFactory::new()->createOne(['tenant_id' => $this->a->id]);
    $document = OnboardingDocumentFactory::new()->uploaded()->createOne(['tenant_id' => $this->a->id, 'onboarding_file_id' => $file->id]);
    $files = fn () => DB::table('onboarding_files')->where('id', $file->id);
    $documents = fn () => DB::table('onboarding_documents')->where('id', $document->id);

    expect(fn () => DB::transaction(fn () => $files()->update(['status' => 'archived'])))->toThrow(QueryException::class, 'onboarding_files_status_check')
        ->and(fn () => DB::transaction(fn () => $files()->update(['status' => 'complete'])))->toThrow(QueryException::class, 'onboarding_files_completed_check')
        ->and(fn () => DB::transaction(fn () => $documents()->update(['status' => 'lost'])))->toThrow(QueryException::class, 'onboarding_documents_status_check')
        ->and(fn () => DB::transaction(fn () => $documents()->update(['status' => 'pending'])))->toThrow(QueryException::class, 'onboarding_documents_file_check')
        ->and(fn () => DB::transaction(fn () => $documents()->update(['status' => 'rejected'])))->toThrow(QueryException::class, 'onboarding_documents_rejection_check')
        ->and(fn () => DB::transaction(fn () => $documents()->update(['rejection_reason' => 'illegible'])))->toThrow(QueryException::class, 'onboarding_documents_rejection_check')
        ->and(fn () => DB::transaction(fn () => $documents()->update(['status' => 'rejected', 'rejection_reason' => 'ugly'])))->toThrow(QueryException::class, 'onboarding_documents_rejection_check');

    expect($documents()->update(['status' => 'rejected', 'rejection_reason' => 'expired']))->toBe(1);
});

it('keeps a requirement name unique per company, whatever its case', function (): void {
    DocumentRequirementFactory::new()->createOne(['tenant_id' => $this->a->id, 'name' => 'Acta de nacimiento']);

    expect(fn () => DB::transaction(fn () => DocumentRequirementFactory::new()->createOne(['tenant_id' => $this->a->id, 'name' => 'ACTA DE NACIMIENTO'])))->toThrow(QueryException::class, 'document_requirements_tenant_name_unique')
        ->and(DocumentRequirementFactory::new()->createOne(['tenant_id' => $this->b->id, 'name' => 'Acta de nacimiento'])->tenant_id)->toBe($this->b->id);
});

it('keeps the contract data encrypted at rest', function (): void {
    $contract = EmploymentContractFactory::new()->createOne(['tenant_id' => $this->a->id, 'marital_status' => 'Soltero', 'nationality' => 'Mexicana', 'address' => 'Río Bravo 214', 'beneficiaries' => [['name' => 'Rosa', 'relationship' => 'madre', 'percent' => 100]]]);
    $row = (array) DB::table('employment_contracts')->where('id', $contract->id)->first();

    workIn($this->a);
    expect(json_encode($row))->not->toContain('Soltero')->not->toContain('Mexicana')->not->toContain('Río Bravo')->not->toContain('Rosa')
        ->and(EmploymentContract::query()->sole()->beneficiaries)->toBe([['name' => 'Rosa', 'relationship' => 'madre', 'percent' => 100]]);
});
