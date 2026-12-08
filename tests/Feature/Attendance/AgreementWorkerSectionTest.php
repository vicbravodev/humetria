<?php

declare(strict_types=1);

use App\Modules\Attendance\Models\WeeklyConfirmation;
use App\Modules\Attendance\Support\AgreementWorkerSection;
use App\Modules\Tenancy\Contracts\CompanyModules;
use App\Modules\Tenancy\Models\Tenant;
use Carbon\CarbonImmutable;
use Database\Factories\Organization\EmployeeFactory;
use Inertia\Testing\AssertableInertia as Assert;

mutates(AgreementWorkerSection::class);

/*
 * The agreement on the electronic record (criterio 5.1) in the person's start and in Pendientes while they have not signed its
 * current version: at Marcar, where it is read and signed before the first mark. Once, never twice.
 */
beforeEach(function (): void {
    $this->tenant = Tenant::factory()->create(['trade_name' => 'Acme', 'slug' => 'acme']);
    workIn($this->tenant);
    $this->ana = EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id, 'name' => 'Ana López']);
});

/** @return list<array<string, mixed>> The sections of the person's tools (their Pendientes: the start is Marcar) whose key is the agreement's. */
function agreementSections(): array
{
    $sections = [];
    test()->get(route('worker.pending', 'acme'))->assertOk()->assertInertia(function (Assert $page) use (&$sections): void {
        $sections = array_values(array_filter($page->toArray()['props']['frame']['sections'], fn (array $section): bool => $section['key'] === 'agreement'));
    });

    return $sections;
}

it('asks the person to sign the agreement once, at Marcar, while they have not signed its current version', function (): void {
    enteredAs($this->ana->id);

    expect(agreementSections())->toBe([[
        'key' => 'agreement',
        'label' => 'Acuerdo por firmar',
        'description' => 'Léalo y fírmelo antes de marcar',
        'href' => route('attendance.device.punch.show', 'acme'),
        'pending' => 1,
    ]]);
});

it('asks nothing of a person who already signed it', function (): void {
    agreementAccepted($this->ana->id);
    enteredAs($this->ana->id);

    expect(agreementSections())->toBe([]);
});

it('asks nothing in a company without the registro de jornada', function (): void {
    resolve(CompanyModules::class)->syncPlan($this->tenant->id, ['vacations'], CarbonImmutable::now(config('app.display_timezone')));
    enteredAs($this->ana->id);

    expect(agreementSections())->toBe([]);
});

it('comes before the week to confirm: it is signed before anything is marked', function (): void {
    WeeklyConfirmation::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'week_start' => '2026-11-30']);
    enteredAs($this->ana->id);

    $this->get(route('worker.pending', 'acme'))->assertInertia(fn (Assert $page) => $page->where('frame.sections.0.key', 'agreement')->where('frame.sections.1.key', 'attendance')->etc());
});

it('is the web portal\'s only: the app\'s start leaves it out, the app signs it in its own flow', function (): void {
    $token = App\Modules\WorkerAccess\Support\AppSessions::open(App\Modules\WorkerAccess\Models\WorkerCredential::factory()->appPhone()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id]))['token'];

    $sections = $this->getJson('/api/worker/v1/companies/acme/home', ['X-App-Version' => '1.0.0', 'Authorization' => 'Bearer '.$token])->assertOk()->json('sections');

    expect(array_column($sections, 'key'))->not->toContain('agreement');
});
