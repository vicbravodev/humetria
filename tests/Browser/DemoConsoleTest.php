<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Demos\Enums\DemoProfile;
use App\Modules\Demos\Enums\Tool;
use App\Modules\Demos\Enums\Workforce;
use App\Modules\Demos\Models\DemoRequest;
use Illuminate\Support\Carbon;

$looks = [
    'light desktop' => [false, false],
    'dark desktop' => [true, false],
    'light mobile' => [false, true],
    'dark mobile' => [true, true],
];

it('shows the superadmin every demo request with its contact links', function (bool $dark, bool $mobile): void {
    signInAsSuperadmin();
    DemoRequest::factory()->create([
        'name' => 'Ana López',
        'email' => 'ana@empresa.mx',
        'whatsapp' => '+525512345678',
        'company' => 'Empresa Ejemplo',
        'profile' => DemoProfile::Consultant,
        'workforce' => Workforce::From51To100,
        'tools' => [Tool::Nom035, Tool::LeySilla],
        'message' => 'Queremos aplicar la Guía III este año.',
        'created_at' => Carbon::parse('2026-10-27 16:05:00', 'UTC'),
    ]);

    visitPage('demos/index', '/admin/demo-requests', $dark, $mobile)
        ->assertSee('Solicitudes de demo')
        ->assertSee('De la landing al alta')
        ->assertSee('Ana López')
        ->assertSee('Empresa Ejemplo')
        ->assertSee('Consultor')
        ->assertSee('51–100 trabajadores')
        ->assertSee('Ley Silla')
        ->assertSee('Queremos aplicar la Guía III este año.')
        ->assertSee('27 oct 2026, 10:05')
        ->assertAttribute('a[href="mailto:ana@empresa.mx"]', 'href', 'mailto:ana@empresa.mx')
        ->assertAttribute('a[href="https://wa.me/525512345678"]', 'href', 'https://wa.me/525512345678')
        ->click('Conversiones de anuncios')
        ->assertSee('Conversiones para Google Ads (CSV)')
        ->assertAttribute('a[download][href="/admin/demo-requests/ad-conversions"]', 'href', '/admin/demo-requests/ad-conversions')
        ->assertSee('Conversiones de iOS (CSV)')
        ->assertAttribute('a[download][href="/admin/demo-requests/ad-conversions/ios"]', 'href', '/admin/demo-requests/ad-conversions/ios');
})->with($looks);

it('searches the requests by name, company or email, and clears the search from the empty state', function (): void {
    signInAsSuperadmin();
    DemoRequest::factory()->create(['name' => 'José Pérez', 'company' => 'Aceros del Norte']);
    DemoRequest::factory()->create(['name' => 'Ana Ruiz', 'company' => 'Textiles Sur']);

    visitPage('demos/index', '/admin/demo-requests')
        ->type('[aria-label="Buscar empresa o contacto"]', 'aceros')
        ->assertQueryStringHas('q', 'aceros')
        ->assertSee('José Pérez')
        ->assertDontSee('Ana Ruiz')
        ->type('[aria-label="Buscar empresa o contacto"]', 'nadie parecido')
        ->waitForText('Ninguna solicitud coincide')
        ->click('Quitar filtros')
        ->waitForText('Ana Ruiz')
        ->assertSee('José Pérez')
        ->assertNoJavaScriptErrors();
});

it('shows the WhatsApp of a request as people read it, not in E.164', function (): void {
    signInAsSuperadmin();
    DemoRequest::factory()->create(['name' => 'Ana López', 'company' => 'Empresa Ejemplo', 'whatsapp' => '+525512345678']);

    visit('/admin/demo-requests')
        ->assertSee('55 1234 5678')
        ->assertDontSee('+525512345678');
});

it('says so when nobody has asked for a demo yet', function (bool $dark): void {
    signInAsSuperadmin();

    visitPage('demos/index', '/admin/demo-requests', $dark)
        ->assertSee('Aún no hay solicitudes');
})->with(['light' => false, 'dark' => true]);

it('moves between pages of 25 requests', function (): void {
    signInAsSuperadmin();
    // Fixed text: Faker's company names can carry English words the page check rejects.
    DemoRequest::factory()->count(25)->create(['name' => 'Ana López', 'company' => 'Empresa Ejemplo', 'created_at' => now()]);
    DemoRequest::factory()->create(['name' => 'Rosa Medina', 'company' => 'Empresa Ejemplo', 'created_at' => now()->subYear()]);

    visitPage('demos/index', '/admin/demo-requests')
        ->assertSee('Página 1 de 2')
        ->assertDontSee('Rosa Medina')
        ->click('Ver más antiguas')
        ->assertSee('Página 2 de 2')
        ->assertSee('Rosa Medina')
        ->assertSee('Ver más recientes');
});

it('fits both page buttons on a phone', function (): void {
    signInAsSuperadmin();
    DemoRequest::factory()->count(26)->create(['name' => 'Ana López', 'company' => 'Empresa Ejemplo']);

    resizeTo(visitPage('demos/index', '/admin/demo-requests', mobile: true), 375)
        ->assertScript(spilledOut(), '');
});

it('links the console from the sidebar only for the superadmin', function (): void {
    signInAsSuperadmin();

    visit('/admin')
        ->click('Ventas')
        ->click('Solicitudes de demo')
        ->assertScript(pathBecomes('/admin/demo-requests'), true)
        ->assertPathIs('/admin/demo-requests');

    $this->actingAs(User::factory()->create());

    visit('/admin')->assertDontSee('Solicitudes de demo');
});

it('takes a phone to the request chosen, below the list', function (): void {
    signInAsSuperadmin();
    DemoRequest::factory()->create(['name' => 'Ana López', 'created_at' => now()]);
    DemoRequest::factory()->count(6)->create(['created_at' => now()->subDays(2)]);
    DemoRequest::factory()->create(['name' => 'Rosa Medina', 'message' => 'Después', 'created_at' => now()->subDays(3)]);

    visit('/admin/demo-requests')->on()->mobile()
        ->click('Rosa Medina')
        ->assertSeeIn('@demo-request-detail', 'Rosa Medina')
        ->assertScript('() => document.activeElement.getAttribute("data-test")', 'demo-request-detail')
        ->assertScript(eventually('() => { const box = document.querySelector(\'[data-test="demo-request-detail"]\').getBoundingClientRect(); return box.top >= 0 && box.top < window.innerHeight; }'), true)
        ->assertNoJavaScriptErrors();
});

it('takes a phone to the start of the request even when the panel was out of sight', function (): void {
    signInAsSuperadmin();
    DemoRequest::factory()->create(['name' => 'Ana López', 'created_at' => now()]);
    DemoRequest::factory()->count(6)->create(['created_at' => now()->subDays(2)]);
    DemoRequest::factory()->create(['name' => 'Rosa Medina', 'message' => 'Después', 'created_at' => now()->subDays(3)]);

    // The page stays at the top and the choice is made from there: the panel, taller than the phone, is wholly below.
    visit('/admin/demo-requests')->on()->mobile()
        ->assertSee('Rosa Medina')
        ->assertScript('() => { window.scrollTo(0, 0); [...document.querySelectorAll(\'[aria-label="Solicitudes"] button\')].find((button) => button.textContent.includes("Rosa Medina")).click(); return true; }', true)
        ->assertSeeIn('@demo-request-detail', 'Rosa Medina')
        ->assertScript(eventually('() => { const box = document.querySelector(\'[data-test="demo-request-detail"]\').getBoundingClientRect(); return box.top >= document.querySelector("header").getBoundingClientRect().bottom && box.top < window.innerHeight / 2; }'), true)
        ->assertNoJavaScriptErrors();
});

it('opens the newest request and shows another one when chosen from the list', function (): void {
    signInAsSuperadmin();
    DemoRequest::factory()->create(['name' => 'Ana López', 'company' => 'Empresa Ejemplo', 'message' => 'Primero', 'created_at' => now()]);
    DemoRequest::factory()->create(['name' => 'Rosa Medina', 'company' => 'Empresa Ejemplo', 'message' => 'Después', 'created_at' => now()->subDay()]);

    visitPage('demos/index', '/admin/demo-requests')
        ->assertSeeIn('@demo-request-detail', 'Ana López')
        ->assertSee('Primero')
        ->click('Rosa Medina')
        ->assertSeeIn('@demo-request-detail', 'Rosa Medina')
        ->assertSee('Después')
        ->assertAttribute('li button[aria-current="true"]', 'aria-current', 'true')
        ->assertNoJavaScriptErrors();
});

it('shows the tabs with their counts and the follow-up of the request', function (bool $dark, bool $mobile): void {
    signInAsSuperadmin();
    DemoRequest::factory()->create(['name' => 'Ana López', 'company' => 'Empresa Ejemplo', 'created_at' => now()]);
    DemoRequest::factory()->create(['name' => 'Rosa Medina', 'company' => 'Otra Empresa', 'status' => App\Modules\Demos\Enums\DemoStatus::Contacted, 'note' => 'Quedó de contestar', 'created_at' => now()->subDay()]);

    visitPage('demos/index', '/admin/demo-requests', $dark, $mobile)
        ->assertSee('Contactadas')
        ->assertSee('Seguimiento')
        ->assertSee('Nota interna')
        ->assertSee('Crear empresa');
})->with($looks);

it('says why a tab of requests is empty', function (bool $dark): void {
    signInAsSuperadmin();
    DemoRequest::factory()->create();

    visitPage('demos/index', '/admin/demo-requests?status=discarded', $dark)
        ->assertSee('No hay solicitudes en este estado');
})->with(['light' => false, 'dark' => true]);

it('offers to open the company a request became', function (): void {
    signInAsSuperadmin();
    $tenant = App\Modules\Tenancy\Models\Tenant::factory()->create(['trade_name' => 'Grupo Ejemplo']);
    DemoRequest::factory()->create(['status' => App\Modules\Demos\Enums\DemoStatus::Converted, 'tenant_id' => $tenant->id]);

    visitPage('demos/index', '/admin/demo-requests')
        ->assertSee('Ver empresa')
        ->click('Ver empresa')
        ->assertScript(pathBecomes("/admin/companies/{$tenant->id}"), true)
        ->assertPathIs("/admin/companies/{$tenant->id}");
});

it('opens the new company dialog filled from the demo request', function (bool $dark, bool $mobile): void {
    signInAsSuperadmin();
    $request = DemoRequest::factory()->create(['company' => 'Empresa Ejemplo', 'name' => 'Ana López', 'email' => 'ana@empresa.mx']);

    visitPage('tenancy/index', "/admin/companies?demo={$request->id}", $dark, $mobile)
        ->assertSee('Viene de la solicitud de Ana López')
        ->assertValue('input[name="trade_name"]', 'Empresa Ejemplo')
        ->assertValue('input[name="slug"]', 'empresa-ejemplo');
})->with($looks);

it('says in the detail what channel a request arrived by and, when it differs, its first contact', function (bool $dark, bool $mobile): void {
    signInAsSuperadmin();
    DemoRequest::factory()->fromCampaign('anuncios', 'pago', 'nom-035')->create([
        'name' => 'Ana López', 'company' => 'Empresa Ejemplo', 'message' => null,
        'first_utm_source' => 'boletin', 'first_utm_medium' => 'correo', 'first_utm_campaign' => null,
    ]);

    visitPage('demos/index', '/admin/demo-requests', $dark, $mobile)
        ->assertSeeIn('@demo-request-detail', 'Origen')
        ->assertSeeIn('@demo-request-detail', 'anuncios / pago · nom-035')
        ->assertSeeIn('@demo-request-detail', 'Primer contacto')
        ->assertSeeIn('@demo-request-detail', 'boletin / correo')
        ->assertDontSee('Sin dato');
})->with($looks);

it('says "Sin dato", and that it is not direct traffic, when nobody knows where a request came from', function (): void {
    signInAsSuperadmin();
    DemoRequest::factory()->create(['name' => 'Ana López', 'company' => 'Empresa Ejemplo']);

    visitPage('demos/index', '/admin/demo-requests')
        ->assertSeeIn('@demo-request-detail', 'Origen')
        ->assertSeeIn('@demo-request-detail', 'Sin dato')
        ->assertSeeIn('@demo-request-detail', 'No significa tráfico directo')
        ->assertDontSee('Primer contacto');
});
