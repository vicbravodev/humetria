<?php

declare(strict_types=1);

use App\Modules\Tenancy\Actions\SetEmployerRegistration;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Http\Requests\EmployerRegistrationRequest;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;
use App\Modules\Tenancy\Support\LegalDataPage;
use Illuminate\Support\Facades\Log;
use Inertia\Support\SessionKey;
use Inertia\Testing\AssertableInertia as Assert;

mutates(SetEmployerRegistration::class, LegalDataPage::class, EmployerRegistrationRequest::class);

beforeEach(function (): void {
    $this->tenant = Tenant::factory()->create(['slug' => 'acme', 'legal_name' => 'Aceros del Norte, S.A. de C.V.', 'rfc' => 'ANO010203AB1', 'trade_name' => 'Aceros del Norte']);
    $this->owner = ownerOf($this->tenant);
});

it('lives at /admin/{company}/legal', function (): void {
    expect(route('tenant.legal.edit', 'acme', absolute: false))->toBe('/admin/acme/legal')
        ->and(route('tenant.legal.update', 'acme', absolute: false))->toBe('/admin/acme/legal');
});

it('sends guests to the login', function (): void {
    $this->get(route('tenant.legal.edit', 'acme'))->assertRedirect(route('company.login', 'acme'));
});

it('shows the company\'s legal data, its employer registration and which one each center uses', function (): void {
    $this->tenant->forceFill(['employer_registration' => 'Y5412345101'])->save();
    WorkCenter::factory()->for($this->tenant)->create(['name' => 'Bodega', 'employer_registration' => null]);
    WorkCenter::factory()->for($this->tenant)->create(['name' => 'Planta Apodaca', 'employer_registration' => 'Y5467890103']);

    $this->actingAs($this->owner)
        ->get(route('tenant.legal.edit', $this->tenant))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('tenancy/legal')
            ->where('legal', ['legalName' => 'Aceros del Norte, S.A. de C.V.', 'rfc' => 'ANO010203AB1', 'tradeName' => 'Aceros del Norte'])
            ->where('employerRegistration', 'Y5412345101')
            ->has('centers.data', 2)
            ->where('centers.data.0', fn (mixed $center): bool => $center['name'] === 'Bodega' && $center['registration'] === 'Y5412345101' && $center['fromCompany'] === true)
            ->where('centers.data.1', fn (mixed $center): bool => $center['name'] === 'Planta Apodaca' && $center['registration'] === 'Y5467890103' && $center['fromCompany'] === false));
});

it('pages the centers 25 at a time and leaves out the archived ones', function (): void {
    WorkCenter::factory()->for($this->tenant)->count(26)->create();
    WorkCenter::factory()->for($this->tenant)->create(['archived_at' => now()]);

    $this->actingAs($this->owner)
        ->get(route('tenant.legal.edit', $this->tenant))
        ->assertInertia(fn (Assert $page) => $page->has('centers.data', 25)->where('centers.total', 26)->etc());
});

it('shows a center with neither its own registration nor the company\'s without any', function (): void {
    WorkCenter::factory()->for($this->tenant)->create();

    $this->actingAs($this->owner)
        ->get(route('tenant.legal.edit', $this->tenant))
        ->assertInertia(fn (Assert $page) => $page
            ->where('employerRegistration', null)
            ->where('centers.data.0.registration', null)
            ->where('centers.data.0.fromCompany', false)
            ->etc());
});

it('lets the owner and RH save the company\'s registration, written with or without dashes', function (TenantRole $role, string $written): void {
    Log::spy();

    $this->actingAs($role === TenantRole::Owner ? $this->owner : memberOf($this->tenant, $role))
        ->put(route('tenant.legal.update', $this->tenant), ['employer_registration' => $written])
        ->assertRedirect(route('tenant.legal.edit', $this->tenant))
        ->assertSessionHas(SessionKey::FLASH_DATA, ['toast' => ['type' => 'success', 'message' => 'Registro patronal guardado.']]);

    expect($this->tenant->fresh()->employer_registration)->toBe('Y5412345101');
    Log::shouldHaveReceived('info')->once()->with('tenant.employer_registration_changed', ['tenant_id' => $this->tenant->id]);
})->with([TenantRole::Owner, TenantRole::Hr])->with(['plain' => 'Y5412345101', 'with dashes' => 'y54-12345-10-1', 'with spaces' => ' Y54 12345 10 1 ']);

it('takes it away when the field comes empty', function (): void {
    $this->tenant->forceFill(['employer_registration' => 'Y5412345101'])->save();

    $this->actingAs($this->owner)->put(route('tenant.legal.update', $this->tenant), ['employer_registration' => ''])->assertSessionHasNoErrors();

    expect($this->tenant->fresh()->employer_registration)->toBeNull();
});

it('logs nothing when it stays the same', function (): void {
    $this->tenant->forceFill(['employer_registration' => 'Y5412345101'])->save();
    Log::spy();

    $this->actingAs($this->owner)->put(route('tenant.legal.update', $this->tenant), ['employer_registration' => 'Y54-12345-10-1'])->assertRedirect();

    Log::shouldNotHaveReceived('info', ['tenant.employer_registration_changed', Mockery::any()]);
});

it('refuses a registration that is not a letter and ten digits, in Spanish', function (string $written): void {
    $this->actingAs($this->owner)
        ->from(route('tenant.legal.edit', $this->tenant))
        ->put(route('tenant.legal.update', $this->tenant), ['employer_registration' => $written])
        ->assertSessionHasErrors(['employer_registration' => 'Escribe una letra y diez dígitos, como Y54-12345-10-1.']);

    expect($this->tenant->fresh()->employer_registration)->toBeNull();
})->with(['ten characters' => 'Y541234510', 'twelve' => 'Y54123451011', 'a letter among the digits' => 'Y54123451A1', 'digits only' => '54123451011']);

it('refuses a viewer, on the page and before validating a change', function (): void {
    $this->actingAs(memberOf($this->tenant, TenantRole::Viewer));

    $this->get(route('tenant.legal.edit', $this->tenant))->assertForbidden();
    $this->from('/')->put(route('tenant.legal.update', $this->tenant), ['employer_registration' => 'x'])
        ->assertForbidden()
        ->assertSessionHasNoErrors();
});

it('answers 404 to the owner of another company, by its URL, and changes only its own', function (): void {
    $other = Tenant::factory()->create(['slug' => 'otra']);
    $this->actingAs(ownerOf($other));

    $this->get(route('tenant.legal.edit', $this->tenant))->assertNotFound();
    $this->put(route('tenant.legal.update', $this->tenant), ['employer_registration' => 'Y5412345101'])->assertNotFound();

    expect($this->tenant->fresh()->employer_registration)->toBeNull();
});

it('does not let the request change the legal name or the RFC', function (): void {
    $this->actingAs($this->owner)->put(route('tenant.legal.update', $this->tenant), ['employer_registration' => 'Y5412345101', 'legal_name' => 'Otra', 'rfc' => 'XAXX010101000']);

    expect($this->tenant->fresh())->legal_name->toBe('Aceros del Norte, S.A. de C.V.')->rfc->toBe('ANO010203AB1');
});

it('is not a page of a union, which keeps no record of the working day', function (): void {
    $union = Tenant::factory()->union()->create(['slug' => 'sindicato']);
    $this->actingAs(ownerOf($union));

    $this->get(route('tenant.legal.edit', $union))->assertNotFound();
});
