<?php

declare(strict_types=1);

use App\Data\PendingItem;
use App\Models\User;
use App\Modules\Onboarding\Enums\FileStatus;
use App\Modules\Onboarding\Models\OnboardingFile;
use App\Modules\Onboarding\Support\OnboardingPendingWork;
use App\Modules\Tenancy\Actions\CreateCompanyRole;
use App\Modules\Tenancy\Contracts\CompanyModules;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\TenantMembership;
use App\Modules\Tenancy\Support\PendingInbox;
use Carbon\CarbonImmutable;
use Database\Factories\Onboarding\OnboardingDocumentFactory;
use Database\Factories\Onboarding\OnboardingFileFactory;
use Database\Factories\Organization\EmployeeFactory;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

mutates(OnboardingPendingWork::class);

beforeEach(function (): void {
    Carbon::setTestNow('2026-11-20 18:00:00');
    $this->tenant = Tenant::factory()->create(['slug' => 'acme']);
    $this->hr = memberOf($this->tenant, TenantRole::Hr);
});

/** A file of the company in review with `$uploaded` documents handed in at those UTC times, and others already decided. */
function fileToReview(Tenant $tenant, array $uploaded, string $name = 'Mariana López', ?string $hiredOn = '2026-12-01', FileStatus $status = FileStatus::Review): OnboardingFile
{
    $employee = EmployeeFactory::new()->createOne(['tenant_id' => $tenant->id, 'name' => $name, 'hired_on' => $hiredOn]);
    $file = OnboardingFileFactory::new()->createOne(['tenant_id' => $tenant->id, 'employee_id' => $employee->id, 'status' => $status, 'completed_at' => $status === FileStatus::Complete ? now() : null]);
    OnboardingDocumentFactory::new()->accepted()->createOne(['tenant_id' => $tenant->id, 'onboarding_file_id' => $file->id]);

    foreach ($uploaded as $at) {
        OnboardingDocumentFactory::new()->uploaded()->createOne(['tenant_id' => $tenant->id, 'onboarding_file_id' => $file->id, 'uploaded_at' => $at]);
    }

    return $file;
}

it('applies only to whoever reviews the documents of onboarding', function (): void {
    workIn($this->tenant);
    $source = resolve(OnboardingPendingWork::class);

    expect($source->module())->toBe('onboarding')
        ->and($source->appliesTo($this->hr))->toBeTrue()
        ->and($source->appliesTo(memberOf($this->tenant, TenantRole::Owner)))->toBeTrue()
        ->and($source->appliesTo(memberOf($this->tenant, TenantRole::Viewer)))->toBeFalse();
});

it('gives nothing to whoever may review documents but not open the files', function (): void {
    fileToReview($this->tenant, ['2026-11-19 15:00:00']);
    $role = app(CreateCompanyRole::class)->handle($this->tenant, 'Solo revisar', ['review-onboarding-documents'], null, User::factory()->create());
    $person = User::factory()->create();
    TenantMembership::factory()->for($this->tenant)->for($person)->role(TenantRole::Viewer)->create();
    DB::table('model_has_roles')->where('tenant_id', $this->tenant->id)->where('model_id', $person->id)->update(['role_id' => $role->id]);
    workIn($this->tenant);
    $source = resolve(OnboardingPendingWork::class);

    expect($person->can('review-onboarding-documents'))->toBeTrue()
        ->and($source->appliesTo($person))->toBeFalse()
        ->and($source->count($person))->toBe(0)
        ->and($source->items($person, 10))->toBe([]);
});

it('lists a file in review with its documents to review, its person and the day the oldest came', function (): void {
    // Handed in at 19:00 of the 18th in Mexico City, already the 19th in UTC.
    $file = fileToReview($this->tenant, ['2026-11-19 01:00:00', '2026-11-19 15:00:00']);
    workIn($this->tenant);

    expect(resolve(OnboardingPendingWork::class)->items($this->hr, 10))->toEqual([
        new PendingItem('onboarding', '2 documentos por revisar', 'Mariana López', 'Ingresa el 1 de diciembre de 2026', '2026-11-18', null, "/admin/acme/onboarding/files/{$file->id}", 'Revisar'),
    ]);
});

it('says one document in singular and leaves out the start day it does not know', function (): void {
    fileToReview($this->tenant, ['2026-11-19 15:00:00'], hiredOn: null);
    workIn($this->tenant);

    $item = resolve(OnboardingPendingWork::class)->items($this->hr, 10)[0];

    expect($item->title)->toBe('1 documento por revisar')->and($item->detail)->toBeNull();
});

it('leaves out what is not waiting for review, and counts what it lists', function (): void {
    fileToReview($this->tenant, ['2026-11-19 15:00:00']);
    // In review but with nothing handed in, or handed in while still collecting, complete or cancelled.
    fileToReview($this->tenant, []);
    fileToReview($this->tenant, ['2026-11-19 15:00:00'], status: FileStatus::Collecting);
    fileToReview($this->tenant, ['2026-11-19 15:00:00'], status: FileStatus::Complete);
    fileToReview($this->tenant, ['2026-11-19 15:00:00'], status: FileStatus::Cancelled);
    // Another company's.
    fileToReview(Tenant::factory()->create(), ['2026-11-19 15:00:00']);
    workIn($this->tenant);
    $source = resolve(OnboardingPendingWork::class);

    expect($source->items($this->hr, 10))->toHaveCount(1)->and($source->count($this->hr))->toBe(1);
});

it('lists the file whose oldest document waits longest first, up to the limit', function (): void {
    fileToReview($this->tenant, ['2026-11-19 15:00:00'], 'Tercera');
    fileToReview($this->tenant, ['2026-11-19 16:00:00', '2026-11-10 15:00:00'], 'Primera');
    fileToReview($this->tenant, ['2026-11-15 15:00:00'], 'Segunda');
    workIn($this->tenant);
    $source = resolve(OnboardingPendingWork::class);

    expect(array_map(fn (PendingItem $item): ?string => $item->subject, $source->items($this->hr, 2)))->toBe(['Primera', 'Segunda'])
        ->and(array_map(fn (PendingItem $item): ?string => $item->subject, $source->items($this->hr, 10)))->toBe(['Primera', 'Segunda', 'Tercera']);
});

it('counts in one query', function (): void {
    fileToReview($this->tenant, ['2026-11-19 15:00:00']);
    fileToReview($this->tenant, ['2026-11-19 15:00:00']);
    workIn($this->tenant);
    $source = resolve(OnboardingPendingWork::class);
    // The permissions of the person are read once a request, before.
    $source->appliesTo($this->hr);

    $this->expectsDatabaseQueryCount(1);

    expect($source->count($this->hr))->toBe(2);
});

it('reaches the inbox of Pendientes of a company with Ingreso', function (): void {
    fileToReview($this->tenant, ['2026-11-19 15:00:00']);
    resolve(CompanyModules::class)->syncPlan($this->tenant->id, ['onboarding'], CarbonImmutable::now(config()->string('app.display_timezone')));
    // Reloaded: the company in memory still says it has no module rows, which would give it every module.
    workIn($this->tenant->refresh());

    expect(resolve(PendingInbox::class)->counts($this->hr))->toBe(['signups' => 0, 'onboarding' => 1]);
});
