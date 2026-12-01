<?php

declare(strict_types=1);

use App\Modules\Tenancy\Models\Tenant;

$looks = [
    'light desktop' => [false, false],
    'dark desktop' => [true, false],
    'light mobile' => [false, true],
    'dark mobile' => [true, true],
];

it('shows the owner the channels of the company', function (bool $dark, bool $mobile): void {
    config(['whatsapp.enabled' => true]);
    [, $account] = paidCompany();
    $tenant = planFor($account, tenant: Tenant::factory()->create(['slug' => 'acme', 'trade_name' => 'Acme']));
    test()->actingAs(ownerOf($tenant));

    visitPage('tenancy/channels', '/admin/acme/channels', $dark, $mobile)
        ->assertSee('Canales de comunicación')
        ->assertSee('Correo')
        ->assertSee('WhatsApp')
        ->assertSee('costo adicional')
        ->assertSee('Guardar');
})->with($looks);

it('turns each channel on in one group and caps WhatsApp by picking, with the most the month can cost', function (bool $dark, bool $mobile): void {
    config(['whatsapp.enabled' => true]);
    [, $account] = paidCompany();
    $tenant = planFor($account, tenant: Tenant::factory()->create(['slug' => 'acme', 'trade_name' => 'Acme']));
    Database\Factories\Tenancy\TenantChannelFactory::new()->for($tenant)->whatsAppEnabled()->create();
    test()->actingAs(ownerOf($tenant));

    visitPage('tenancy/channels', '/admin/acme/channels', $dark, $mobile)
        ->assertSee('Canales activos')
        ->assertSee('Tope de mensajes al mes')
        ->assertSee('El de tu plan')
        ->assertSee('Tu plan permite hasta')
        ->assertSee('Como máximo')
        ->assertDontSee('Mensajes al mes, de 1 a 20,000')
        ->click('Otro')
        ->assertSee('Mensajes al mes, de 1 a 20,000');
})->with($looks);

it('says on the demo that a guided session sends WhatsApp for real, by mail and WhatsApp at once', function (): void {
    config(['whatsapp.enabled' => true]);
    $tenant = Tenant::factory()->demo()->create(['slug' => 'demo-acme']);
    test()->actingAs(ownerOf($tenant));

    visit('/admin/demo-acme/channels')
        ->assertSee('En una sesión guiada, la demo manda WhatsApp de verdad.')
        ->assertSee('salen por correo y WhatsApp a la vez')
        ->assertDontSee('nunca manda WhatsApp')
        ->assertNoJavaScriptErrors();
});

it('tells the staff working as the owner that only the owner saves the channels, with no button that answers 404', function (): void {
    config(['whatsapp.enabled' => true]);
    [, $account] = paidCompany();
    $tenant = planFor($account, tenant: Tenant::factory()->create(['slug' => 'acme', 'trade_name' => 'Acme']));
    ownerOf($tenant);
    test()->actingAs(superadmin())->post(route('companies.impersonate', $tenant), supportEntry());

    visit('/admin/acme/channels')
        ->assertSee('Solo el dueño de la empresa puede cambiar los canales')
        ->assertDontSee('Guardar')
        ->assertNoJavaScriptErrors();
});

it('tells the owner that WhatsApp is paused until they accept the new words', function (): void {
    config(['whatsapp.enabled' => true]);
    [, $account] = paidCompany();
    $tenant = planFor($account, tenant: Tenant::factory()->create(['slug' => 'acme', 'trade_name' => 'Acme']));
    Database\Factories\Tenancy\TenantChannelFactory::new()->for($tenant)->whatsAppEnabled()->create(['consent_wording_version' => '2026-11-18']);
    test()->actingAs(ownerOf($tenant));

    visit('/admin/acme/channels')
        ->assertSee('WhatsApp en pausa: acepta el texto nuevo para volver a escribirle a tu gente por WhatsApp.')
        ->assertNoJavaScriptErrors();
});

it('shows the owner the notice topics and saves one turned off by WhatsApp', function (bool $dark, bool $mobile): void {
    config(['whatsapp.enabled' => true]);
    [, $account] = paidCompany();
    $tenant = planFor($account, tenant: Tenant::factory()->create(['slug' => 'acme', 'trade_name' => 'Acme']));
    Database\Factories\Tenancy\TenantChannelFactory::new()->for($tenant)->whatsAppEnabled()->create();
    App\Modules\Messaging\Models\Delivery::factory()->create(['tenant_id' => $tenant->id, 'template' => 'leave_decision_v1', 'invitation_type' => 'worker_portal_notice', 'accepted_at' => now()->subDay()]);
    test()->actingAs(ownerOf($tenant));

    visitPage('tenancy/channels', '/admin/acme/channels', $dark, $mobile)
        ->assertSee('Avisos')
        ->assertSee('La persona puede apagarlo')
        ->assertSee('La NOM-035 tiene plazos')
        ->assertSee('Lo decide cada candidato con su casilla')
        ->assertSee('MXN al mes')
        ->assertSee('Nadie')
        ->assertDontSee('En pausa')
        ->click('[aria-label="WhatsApp: Vacaciones"]')
        ->assertSee('Apagado')
        ->click('Guardar avisos')
        ->assertSee('Guardamos los avisos.');

    expect(App\Modules\Tenancy\Models\TenantNoticeTopic::query()->withoutGlobalScopes()->where('tenant_id', $tenant->id)->sole()->whatsapp_enabled)->toBeFalse();
})->with($looks);

it('tells the owner the notices go only by mail while WhatsApp is paused', function (): void {
    config(['whatsapp.enabled' => true]);
    [, $account] = paidCompany();
    $tenant = planFor($account, tenant: Tenant::factory()->create(['slug' => 'acme', 'trade_name' => 'Acme']));
    Database\Factories\Tenancy\TenantChannelFactory::new()->for($tenant)->whatsAppEnabled()->create(['consent_wording_version' => '2026-11-18']);
    test()->actingAs(ownerOf($tenant));

    visit('/admin/acme/channels')
        ->assertSee('En pausa')
        ->assertSee('Mientras WhatsApp esté en pausa, todos los avisos salen solo por correo.')
        ->assertNoJavaScriptErrors();
});
