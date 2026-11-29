<?php

declare(strict_types=1);

use App\Modules\Assistant\Support\Readers\OnboardingReader;
use App\Modules\Assistant\Tools\GetComplianceOverview;
use App\Modules\Onboarding\Enums\FileStatus;
use App\Modules\Organization\Models\Employee;
use App\Modules\Tenancy\Contracts\CompanyModules;
use App\Modules\Tenancy\Models\Tenant;
use Carbon\CarbonImmutable;
use Database\Factories\Onboarding\OnboardingDocumentFactory;
use Database\Factories\Onboarding\OnboardingFileFactory;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

mutates(OnboardingReader::class);

beforeEach(function (): void {
    $this->a = Tenant::factory()->create();
    $this->scope = assistantScopeIn($this->a);
});

/** The line of Ingreso in the overview, or null when Humi does not tell it. */
function onboardingLine(object $test): ?array
{
    return array_values(array_filter(toolCard(GetComplianceOverview::class, $test->scope)['rows'], fn (array $row): bool => $row['key'] === 'onboarding'))[0] ?? null;
}

it('says a company without onboardings in progress has none', function (): void {
    OnboardingFileFactory::new()->complete()->createOne(['tenant_id' => $this->a->id]);

    expect(onboardingLine($this))->toMatchArray(['label' => 'Ingresos', 'state' => 'not_applicable', 'stateLabel' => 'Sin ingresos en curso', 'summary' => 'No tienes ingresos en curso.']);
});

it('tells the onboardings by their counts, never who nor which document', function (): void {
    $employee = Employee::factory()->create(['tenant_id' => $this->a->id, 'name' => 'Gerardo Treviño Flores']);
    $file = OnboardingFileFactory::new()->createOne(['tenant_id' => $this->a->id, 'employee_id' => $employee->id]);
    OnboardingDocumentFactory::new()->createOne(['tenant_id' => $this->a->id, 'onboarding_file_id' => $file->id, 'name' => 'Comprobante de domicilio']);
    OnboardingDocumentFactory::new()->createOne(['tenant_id' => $this->a->id, 'onboarding_file_id' => OnboardingFileFactory::new()->createOne(['tenant_id' => $this->a->id])->id]);

    $line = onboardingLine($this);

    expect($line)->toMatchArray(['state' => 'in_progress', 'stateLabel' => 'En curso', 'summary' => 'Tienes 2 ingresos en curso. 2 ingresos con documentos pendientes.'])
        ->and(json_encode($line))->not->toContain('Gerardo')->not->toContain('domicilio');
});

it('is pending while a document waits for review', function (): void {
    $file = OnboardingFileFactory::new()->createOne(['tenant_id' => $this->a->id, 'status' => FileStatus::Review]);
    OnboardingDocumentFactory::new()->uploaded()->createOne(['tenant_id' => $this->a->id, 'onboarding_file_id' => $file->id]);

    expect(onboardingLine($this))->toMatchArray(['state' => 'pending', 'stateLabel' => 'Pendiente', 'summary' => 'Tienes 1 ingreso en curso. 1 ingreso con documentos por revisar.']);
});

it('links to «Ingresos», which whoever hears the line may open', function (): void {
    expect(onboardingLine($this)['link'] ?? null)->toBe("/admin/{$this->a->slug}/onboarding");
});

it('tells nothing to whoever may not see onboarding', function (): void {
    Role::query()->whereNull('tenant_id')->where('name', 'hr')->sole()->revokePermissionTo('view-onboarding');
    resolve(PermissionRegistrar::class)->forgetCachedPermissions();
    $this->scope = assistantScopeIn($this->a);

    expect(onboardingLine($this))->toBeNull();
});

it('tells nothing to a company without the module, and tells it to one whose plan has it', function (): void {
    resolve(CompanyModules::class)->syncPlan($this->a->id, ['nom035'], CarbonImmutable::now(config()->string('app.display_timezone')));

    expect(onboardingLine($this))->toBeNull();

    resolve(CompanyModules::class)->syncPlan($this->a->id, ['onboarding'], CarbonImmutable::now(config()->string('app.display_timezone')));

    expect(onboardingLine($this))->not->toBeNull();
});
