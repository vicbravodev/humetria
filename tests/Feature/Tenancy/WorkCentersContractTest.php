<?php

declare(strict_types=1);

use App\Modules\Tenancy\Contracts\WorkCenters;
use App\Modules\Tenancy\Data\WorkCenterProfile;
use App\Modules\Tenancy\Data\WorkCenterSummary;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;
use App\Modules\Tenancy\Support\CompanyWorkCenters;
use Illuminate\Database\QueryException;

mutates(CompanyWorkCenters::class);

it('pages the company\'s work centers in use, by name', function (): void {
    $tenant = Tenant::factory()->create();
    $north = WorkCenter::factory()->for($tenant)->create(['name' => 'Norte']);
    WorkCenter::factory()->for($tenant)->create(['name' => 'Centro']);
    WorkCenter::factory()->for($tenant)->archived()->create(['name' => 'Archivado']);
    WorkCenter::factory()->for(Tenant::factory()->create())->create(['name' => 'Ajeno']);
    workIn($tenant);

    $page = resolve(WorkCenters::class)->activePage(perPage: 1, pageName: 'centers');

    expect($page->total())->toBe(2)
        ->and($page->getPageName())->toBe('centers')
        ->and(array_map(fn (WorkCenterSummary $center): string => $center->name, $page->items()))->toBe(['Centro']);

    request()->query->set('centers', 2);

    expect(resolve(WorkCenters::class)->activePage(perPage: 1, pageName: 'centers')->items())
        ->toEqual([new WorkCenterSummary($north->id, 'Norte', false, 'Manufactura de autopartes')]);
});

it('finds a work center in use of the company, and no archived or other company\'s one', function (): void {
    $tenant = Tenant::factory()->create();
    $north = WorkCenter::factory()->for($tenant)->create(['name' => 'Norte']);
    $archived = WorkCenter::factory()->for($tenant)->archived()->create();
    $other = WorkCenter::factory()->for(Tenant::factory()->create())->create();
    workIn($tenant);

    expect(resolve(WorkCenters::class)->findActive($north->id))->toEqual(new WorkCenterSummary($north->id, 'Norte', false, 'Manufactura de autopartes'))
        ->and(resolve(WorkCenters::class)->findActive($north->id)?->mainActivity)->toBe('Manufactura de autopartes')
        ->and(resolve(WorkCenters::class)->findActive($archived->id))->toBeNull()
        ->and(resolve(WorkCenters::class)->findActive($other->id))->toBeNull();
});

it('locks a work center in use of the company to change what hangs from it, and no archived or other company\'s one', function (): void {
    $tenant = Tenant::factory()->create();
    $north = WorkCenter::factory()->for($tenant)->create(['name' => 'Norte']);
    $archived = WorkCenter::factory()->for($tenant)->archived()->create();
    $other = WorkCenter::factory()->for(Tenant::factory()->create())->create();
    workIn($tenant);

    expect(resolve(WorkCenters::class)->lockActive($north->id))->toEqual(new WorkCenterSummary($north->id, 'Norte', false, 'Manufactura de autopartes'))
        ->and(resolve(WorkCenters::class)->lockActive($archived->id))->toBeNull()
        ->and(resolve(WorkCenters::class)->lockActive($other->id))->toBeNull()
        ->and(resolve(WorkCenters::class)->lockActive('00000000-0000-4000-8000-000000000000'))->toBeNull();
});

it('describes a work center for a report, archived ones included, and no other company\'s one', function (): void {
    $tenant = Tenant::factory()->create(['legal_name' => 'Autopartes Acme, S.A. de C.V.', 'rfc' => 'AAC010101AB1']);
    $plant = WorkCenter::factory()->for($tenant)->archived()->create(workCenterForm(['interior_number' => null]));
    $other = WorkCenter::factory()->for(Tenant::factory()->create())->create();
    workIn($tenant);

    expect(resolve(WorkCenters::class)->profile($plant->id))->toEqual(new WorkCenterProfile(
        id: $plant->id,
        name: 'Planta Querétaro',
        legalName: 'Autopartes Acme, S.A. de C.V.',
        rfc: 'AAC010101AB1',
        address: 'Av. 5 de Febrero 1200, col. Zona Industrial Benito Juárez, C.P. 76120, Querétaro, Querétaro',
        mainActivity: 'Manufactura de autopartes',
        municipality: 'Querétaro',
        state: 'Querétaro',
        postalCode: '76120',
    ))->and(resolve(WorkCenters::class)->profile($other->id))->toBeNull();
});

it('gives a center\'s employer registration with the IMSS to the report, null while the company has not said it', function (): void {
    $tenant = Tenant::factory()->create();
    $plant = WorkCenter::factory()->for($tenant)->create(['employer_registration' => 'Y5412345101']);
    $office = WorkCenter::factory()->for($tenant)->create();
    workIn($tenant);

    expect(resolve(WorkCenters::class)->profile($plant->id)?->employerRegistration)->toBe('Y5412345101')
        ->and(resolve(WorkCenters::class)->profile($office->id)?->employerRegistration)->toBeNull()
        ->and(resolve(WorkCenters::class)->profile($office->id)?->employerRegistrationIsCompanys)->toBeFalse();
});

it('gives a center without its own employer registration the company\'s, and says which one it is', function (): void {
    $tenant = Tenant::factory()->create(['employer_registration' => 'Y5400000001']);
    $plant = WorkCenter::factory()->for($tenant)->create(['employer_registration' => 'Y5412345101']);
    $office = WorkCenter::factory()->for($tenant)->create();
    workIn($tenant);

    $own = resolve(WorkCenters::class)->profile($plant->id);
    $inherited = resolve(WorkCenters::class)->profile($office->id);

    expect($own?->employerRegistration)->toBe('Y5412345101')
        ->and($own?->employerRegistrationIsCompanys)->toBeFalse()
        ->and($inherited?->employerRegistration)->toBe('Y5400000001')
        ->and($inherited?->employerRegistrationIsCompanys)->toBeTrue();
});

it('keeps in the database only a company employer registration of a letter and ten digits', function (string $registration): void {
    expect(fn () => Tenant::factory()->create(['employer_registration' => $registration]))
        ->toThrow(QueryException::class, 'tenants_employer_registration_format');
})->with(['ten characters' => 'Y541234510', 'lowercase' => 'y5412345101', 'blank' => '']);

it('keeps in the database only an employer registration of a letter and ten digits', function (string $registration): void {
    $tenant = Tenant::factory()->create();

    expect(fn () => WorkCenter::factory()->for($tenant)->create(['employer_registration' => $registration]))
        ->toThrow(QueryException::class, 'work_centers_employer_registration_format');
})->with(['ten characters' => 'Y541234510', 'twelve characters' => 'Y54123451011', 'lowercase' => 'y5412345101', 'a letter among the digits' => 'Y54123451A1', 'blank' => '']);

it('lists the 32 states by code for modules that take an address', function (): void {
    $states = resolve(WorkCenters::class)->states();

    expect($states)->toHaveCount(32)
        ->and($states['QUE'])->toBe('Querétaro')
        ->and($states['CMX'])->toBe('Ciudad de México');
});

it('searches the company\'s work centers in use by name, without caring for case or accents, up to a limit', function (): void {
    $tenant = Tenant::factory()->create();
    WorkCenter::factory()->for($tenant)->create(['name' => 'Planta Querétaro']);
    WorkCenter::factory()->for($tenant)->create(['name' => 'Planta Monterrey']);
    WorkCenter::factory()->for($tenant)->archived()->create(['name' => 'Planta Queretana']);
    WorkCenter::factory()->for(Tenant::factory()->create())->create(['name' => 'Planta Querétaro Ajena']);
    workIn($tenant);
    $centers = resolve(WorkCenters::class);

    expect(array_map(fn (WorkCenterSummary $center): string => $center->name, $centers->search('QUERETARO')))->toBe(['Planta Querétaro'])
        ->and(array_map(fn (WorkCenterSummary $center): string => $center->name, $centers->search('')))->toBe(['Planta Monterrey', 'Planta Querétaro'])
        ->and($centers->search('planta', 1))->toHaveCount(1)
        ->and($centers->search('nada'))->toBe([]);
});
