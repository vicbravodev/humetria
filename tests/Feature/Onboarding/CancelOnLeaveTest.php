<?php

declare(strict_types=1);

use App\Modules\Onboarding\Contracts\OnboardingStanding;
use App\Modules\Onboarding\Enums\DocumentStatus;
use App\Modules\Onboarding\Enums\FileStatus;
use App\Modules\Onboarding\Listeners\CancelOnLeave;
use App\Modules\Onboarding\Models\OnboardingFile;
use App\Modules\Onboarding\Support\FileProgress;
use App\Modules\Organization\Actions\DeactivateEmployee;
use App\Modules\Organization\Events\EmployeeDeactivated;
use App\Modules\Organization\Models\Employee;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use Carbon\CarbonImmutable;
use Database\Factories\Onboarding\OnboardingDocumentFactory;
use Database\Factories\Onboarding\OnboardingFileFactory;
use Illuminate\Support\Facades\Log;
use Inertia\Testing\AssertableInertia as Assert;

mutates(CancelOnLeave::class);

// I3 (final review): the file of someone who leaves while it is still open is cancelled, a terminal state. Nobody could
// finish it, so it no longer counts in «Ingresos» nor for Humi; a rehire opens a fresh one (OpenOnHireTest).

beforeEach(function (): void {
    $this->a = Tenant::factory()->create(['slug' => 'acme']);
    $this->actingAs($this->owner = memberOf($this->a, TenantRole::Owner));
    workIn($this->a);
    $this->person = Employee::factory()->create(['tenant_id' => $this->a->id, 'name' => 'Rosa Elena Garza']);
});

function leaverFile(object $test, FileStatus $status, ?Employee $person = null): OnboardingFile
{
    return OnboardingFileFactory::new()->createOne([
        'tenant_id' => $test->a->id, 'employee_id' => ($person ?? $test->person)->id, 'status' => $status,
        'completed_at' => $status === FileStatus::Complete ? now() : null,
    ]);
}

it('deactivating a person cancels their open file and logs it, without a name', function (FileStatus $status): void {
    $file = leaverFile($this, $status);
    Log::spy();

    resolve(DeactivateEmployee::class)->handle($this->person);

    expect($file->refresh()->status)->toBe(FileStatus::Cancelled)
        ->and($file->completed_at)->toBeNull();
    Log::shouldHaveReceived('info', ['onboarding.file_cancelled', ['file_id' => $file->id, 'employee_id' => $this->person->id]])->once();
})->with(['collecting' => [FileStatus::Collecting], 'review' => [FileStatus::Review]]);

it('leaves a complete file as it is, and the files of everyone else', function (): void {
    $complete = leaverFile($this, FileStatus::Complete);
    $colleague = leaverFile($this, FileStatus::Collecting, Employee::factory()->create(['tenant_id' => $this->a->id]));
    $b = Tenant::factory()->create();
    $elsewhere = OnboardingFileFactory::new()->createOne(['tenant_id' => $b->id, 'employee_id' => Employee::factory()->create(['tenant_id' => $b->id])->id]);

    // The same person id announced for company A never reaches B's file, nor a file of anyone else.
    resolve(CancelOnLeave::class)->handle(new EmployeeDeactivated($this->a->id, $this->person->id, CarbonImmutable::now()));
    resolve(CancelOnLeave::class)->handle(new EmployeeDeactivated($this->a->id, $elsewhere->employee_id, CarbonImmutable::now()));

    expect($complete->refresh()->status)->toBe(FileStatus::Complete)
        ->and($colleague->refresh()->status)->toBe(FileStatus::Collecting)
        ->and(OnboardingFile::query()->withoutGlobalScopes()->findOrFail($elsewhere->id)->status)->toBe(FileStatus::Collecting);
});

it('a cancelled file stays cancelled when RH reviews one of its documents afterwards', function (): void {
    $file = leaverFile($this, FileStatus::Cancelled);
    OnboardingDocumentFactory::new()->uploaded()->createOne(['tenant_id' => $this->a->id, 'onboarding_file_id' => $file->id]);

    resolve(FileProgress::class)->settle($file);

    expect($file->refresh()->status)->toBe(FileStatus::Cancelled);
});

it('Humi and «Ingresos» leave cancelled files out; they wait behind a tab of their own', function (): void {
    $open = leaverFile($this, FileStatus::Collecting, Employee::factory()->create(['tenant_id' => $this->a->id]));
    $cancelled = leaverFile($this, FileStatus::Cancelled);
    OnboardingDocumentFactory::new()->createOne(['tenant_id' => $this->a->id, 'onboarding_file_id' => $cancelled->id, 'status' => DocumentStatus::Pending]);

    expect(resolve(OnboardingStanding::class)->current())->toMatchObject(['open' => 1, 'withPendingDocuments' => 0, 'inReview' => 0]);

    $this->get(route('tenant.onboarding.index', $this->a))->assertInertia(fn (Assert $page) => $page
        ->where('tab', 'all')->has('files.data', 1)->where('files.data.0.id', $open->id)
        ->where('counts', ['review' => 0, 'collecting' => 1, 'complete' => 0, 'cancelled' => 1, 'all' => 1]));
    $this->get(route('tenant.onboarding.index', [$this->a, 'tab' => 'cancelled']))->assertInertia(fn (Assert $page) => $page
        ->where('tab', 'cancelled')->has('files.data', 1)->where('files.data.0.id', $cancelled->id)->where('files.data.0.status', 'cancelled'));
});
