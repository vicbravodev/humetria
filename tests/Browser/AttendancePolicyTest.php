<?php

declare(strict_types=1);

use App\Modules\Attendance\Enums\OutOfZoneRule;
use App\Modules\Attendance\Models\AttendancePolicy;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;

it('shows RH the policy with its defaults explained', function (bool $dark, bool $mobile): void {
    $url = signInToPanel();

    visitPage('attendance/policy', "{$url}/attendance/policy", $dark, $mobile)
        ->assertSee('Política')
        ->assertSee('Valores de inicio')
        ->assertSee('Bloquear (recomendado)')
        ->assertSee('nadie puede marcar fuera de su centro')
        ->assertSee('Hoy Humetría no borra nada');
})->with([
    'light, desktop' => [false, false],
    'dark, desktop' => [true, false],
    'light, phone' => [false, true],
    'dark, phone' => [true, true],
]);

it('never lays «Así queda una marca» over the policy\'s fields, beside the menu of a laptop or wider', function (int $width): void {
    $url = signInToPanel();

    resizeTo(visitPage('attendance/policy', "{$url}/attendance/policy"), $width, 900)
        ->assertSee('Así queda una marca')
        ->assertScript('() => { const aside = document.querySelector("aside[aria-labelledby=policy-preview]").getBoundingClientRect(); return [...document.querySelectorAll("fieldset label, fieldset p")].every((box) => { const rect = box.getBoundingClientRect(); return rect.right <= aside.left || rect.left >= aside.right || rect.bottom <= aside.top || rect.top >= aside.bottom; }); }', true)
        ->assertScript('() => document.documentElement.scrollWidth <= document.documentElement.clientWidth', true);
})->with([1024, 1350, 2000]);

it('lets RH change the policy and keeps it', function (): void {
    $url = signInToPanel();

    visit("{$url}/attendance/policy")
        ->click('Permitir y señalar')
        ->fill('#policy-max_accuracy_m', '60')
        ->click('Pedir el QR al entrar y al salir')
        ->fill('#policy-retention_months', '24')
        ->fill('#policy-late_tolerance_minutes', '15')
        ->assertSee('Solo se muestra: Humetria no descuenta tiempo ni marca faltas.')
        ->click('Guardar política')
        ->waitForText('Política guardada')
        ->assertDontSee('Valores de inicio')
        ->assertNoJavaScriptErrors();

    workIn(Tenant::query()->where('slug', 'acme')->sole());
    expect(AttendancePolicy::query()->sole())
        ->out_of_zone->toBe(OutOfZoneRule::AllowAndFlag)->max_accuracy_m->toBe(60)->require_qr_onsite->toBeFalse()
        ->trusted_may_use_browser->toBeTrue()->retention_months->toBe(24)->late_tolerance_minutes->toBe(15);
});

it('lets RH turn the internal overtime cap on and off, and tells them a center may keep its own', function (bool $dark, bool $mobile): void {
    $url = signInToPanel();

    visitPage('attendance/policy', "{$url}/attendance/policy", $dark, $mobile)
        ->assertSee('La base de la empresa; un centro puede tener la suya.')
        ->click('Tope interno de horas extra')
        ->fill('#policy-internal_overtime_cap_hours', '6')
        ->click('Guardar política')
        ->waitForText('Política guardada')
        ->assertNoJavaScriptErrors();

    workIn(Tenant::query()->where('slug', 'acme')->sole());
    expect(AttendancePolicy::query()->sole()->internal_overtime_cap_hours)->toBe(6);

    visit("{$url}/attendance/policy")
        ->assertValue('#policy-internal_overtime_cap_hours', '6')
        ->click('Tope interno de horas extra')
        ->assertNotPresent('#policy-internal_overtime_cap_hours')
        ->click('Guardar política')
        ->waitForText('Política guardada')
        ->assertNoJavaScriptErrors();

    expect(AttendancePolicy::query()->sole()->internal_overtime_cap_hours)->toBeNull();
})->with([
    'light, desktop' => [false, false],
    'dark, phone' => [true, true],
]);

it('shows how a mark ends up and what changes, before RH saves', function (): void {
    $url = signInToPanel();

    visit("{$url}/attendance/policy")
        ->assertSee('Así queda una marca')
        ->assertSee('Sin cambios por guardar')
        ->assertSee('Con QR, pero fuera de todas las zonas')
        ->assertSee('No se guarda la marca')
        ->assertDontSee('Se guarda sin zona, señalada')
        ->click('Permitir y señalar')
        ->assertSee('Se guarda sin zona, señalada')
        ->assertDontSee('No se guarda la marca')
        ->assertSee('1 cambio sin guardar · quedará en la bitácora')
        ->fill('#policy-max_accuracy_m', '60')
        ->assertSee('Con QR, pero con ubicación peor que 60 m')
        ->assertSee('2 cambios sin guardar · quedarán en la bitácora')
        ->click('Descartar')
        ->assertSee('Sin cambios por guardar')
        ->assertSee('No se guarda la marca')
        ->assertScript('() => document.querySelector("#policy-max_accuracy_m").value', '100')
        ->assertNoJavaScriptErrors()
        ->assertScript(cspViolations(), '[]');
});

it('shows a viewer the policy without letting them change it', function (): void {
    $url = signInToPanel();
    $tenant = Tenant::query()->where('slug', 'acme')->sole();
    $this->actingAs(memberOf($tenant, TenantRole::Viewer));

    visitPage('attendance/policy', "{$url}/attendance/policy")
        ->assertSee('Solo el dueño y RH la cambian')
        ->assertSee('Solo lectura')
        ->assertSee('Tu rol puede ver esta pantalla, pero no modificar nada. Pide al dueño o a RH que te den permiso de edición.')
        ->assertDontSee('Guardar política')
        ->assertScript('() => document.querySelector("#policy-retention_months").matches(":disabled")', true);
});

it('takes RH from the sidebar to the schedules and, through «Ajustes», the policy, lighting Asistencia', function (): void {
    $url = signInToPanel();

    visit($url)
        ->click('[data-sidebar="sidebar"] >> text=Tiempo')
        ->assertScript(settled(), true)
        ->click('[data-sidebar="sidebar"] >> text=Asistencia')
        // The menu has two levels: Asistencia's pages are the tabs under its header.
        ->click('[data-slot="page-tabs"] >> text=Horarios')
        ->waitForText('lo que trabaje de más cuenta como tiempo extra')
        ->assertPathIs("{$url}/attendance/schedules")
        ->assertAttribute('[data-slot="page-tabs"] a[href$="/attendance/schedules"]', 'aria-current', 'page')
        ->assertAttribute('[data-sidebar="sidebar"] a[href$="/attendance"]', 'data-active', 'true')
        // The policy is behind Asistencia's «Ajustes»; Asistencia stays lit on it.
        ->click('[data-slot="page-tabs"] >> text=Ajustes')
        ->click('main a[href$="/attendance/policy"]')
        ->waitForText('Marcas fuera de zona')
        ->assertPathIs("{$url}/attendance/policy")
        ->assertAttribute('[data-sidebar="sidebar"] a[href$="/attendance"]', 'data-active', 'true')
        ->assertNoJavaScriptErrors();
});

it('lets the owner let the centers change their rules, at once (criterio 4.1)', function (bool $dark, bool $mobile): void {
    $url = signInToPanel();

    visitPage('attendance/policy', "{$url}/attendance/policy", $dark, $mobile)
        ->assertSee('Los centros pueden cambiarla')
        ->assertSee('Apagado')
        ->assertSee('Ningún centro tiene reglas propias.')
        ->assertSee('La conservación, la precisión y el personal de confianza siguen siendo de la empresa.')
        ->click('[aria-label="Los centros pueden cambiarla"]')
        ->waitForText('Tus centros ya pueden tener reglas propias')
        ->assertSee('Encendido')
        ->assertNoJavaScriptErrors();

    workIn(Tenant::query()->where('slug', 'acme')->sole());
    expect(AttendancePolicy::query()->sole()->centers_may_override)->toBeTrue();
})->with([
    'light, desktop' => [false, false],
    'dark, phone' => [true, true],
]);

it('shows RH whether the centers may change their rules, with no switch: the owner moves it', function (): void {
    $this->actingAs(memberOf(Tenant::factory()->create(['slug' => 'acme']), TenantRole::Hr));

    visitPage('attendance/policy', '/admin/acme/attendance/policy')
        ->assertSee('Los centros pueden cambiarla')
        ->assertSee('Solo el dueño lo cambia.')
        ->assertNotPresent('[aria-label="Los centros pueden cambiarla"]');
});
