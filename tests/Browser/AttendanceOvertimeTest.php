<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Attendance\Models\AttendancePolicy;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\TenantMembership;
use App\Modules\Tenancy\Models\WorkCenter;
use Database\Factories\Attendance\OvertimeDayFactory;
use Database\Factories\Organization\EmployeeFactory;

/** RH's panel where the company asks to authorize overtime (`$required`), with two days of Ana's week waiting: 6:30 past a cap of 6. */
function overtimePanel(bool $required = true): string
{
    $user = User::factory()->create();
    $tenant = Tenant::factory()->create(['slug' => 'acme']);
    TenantMembership::factory()->for($tenant)->for($user)->role(TenantRole::Owner)->create();
    test()->actingAs($user);
    workIn($tenant);
    AttendancePolicy::factory()->create(['tenant_id' => $tenant->id, 'overtime_requires_authorization' => $required, 'internal_overtime_cap_hours' => 6]);
    $plant = WorkCenter::factory()->for($tenant)->create(['name' => 'Planta Apodaca']);
    $ana = EmployeeFactory::new()->create(['tenant_id' => $tenant->id, 'work_center_id' => $plant->id, 'name' => 'Ana López Garza']);
    OvertimeDayFactory::new()->createOne(['tenant_id' => $tenant->id, 'employee_id' => $ana->id, 'date' => '2026-11-30', 'minutes' => 120]);
    OvertimeDayFactory::new()->createOne(['tenant_id' => $tenant->id, 'employee_id' => $ana->id, 'date' => '2026-12-01', 'minutes' => 270]);

    return '/admin/acme/attendance/overtime';
}

it('shows RH the days that wait for a decision, with the internal cap passed', function (bool $dark, bool $mobile): void {
    visitPage('attendance/overtime', overtimePanel(), $dark, $mobile)
        ->assertSee('Horas extra')
        ->assertSee('Ana López Garza')
        ->assertSee('Planta Apodaca')
        ->assertSee('Lun 30 nov')
        ->assertSee('Pasó tu tope de 6 h')
        ->assertSee('Por autorizar')
        ->assertSee('Autorizar');
})->with([
    'light, desktop' => [false, false],
    'dark, desktop' => [true, false],
    'light, phone' => [false, true],
    'dark, phone' => [true, true],
]);

it('offers «Horas extra» among the tabs of Asistencia, lit on its page, once the menu\'s props arrive', function (): void {
    visitPage('attendance/overtime', overtimePanel())
        ->assertScript('() => new Promise((done) => { const look = () => document.querySelector(\'[data-slot="page-tabs"] a[href$="/admin/acme/attendance/overtime"]\') ? done(true) : setTimeout(look, 50); look(); })', true)
        ->assertScript('() => document.querySelector(\'[data-slot="page-tabs"] a[href$="/admin/acme/attendance/overtime"]\').getAttribute("aria-current")', 'page');
});

it('asks the reason of the chosen days before deciding them', function (): void {
    visitPage('attendance/overtime', overtimePanel())
        ->click('[aria-label="Elegir todos los días de la página"]')
        ->assertSee('2 días elegidos · 6 h 30 min')
        ->click('Autorizar días')
        ->waitForText('Autorizar 2 días de extra')
        ->assertSee('Motivo')
        // The totals the browser adds up are not in the props: the recording hides them (ph-mask), the copy around them stays.
        ->assertScript('() => [...document.querySelectorAll(".ph-mask")].map((node) => node.textContent).filter((text) => text.includes("6 h 30 min")).length', 2)
        ->assertScript('() => [...document.querySelectorAll(".ph-mask")].some((node) => node.textContent.includes("Las horas quedan registradas"))', false)
        ->assertNoJavaScriptErrors();
});

it('says nobody asks to authorize overtime, with the way to the policy', function (bool $dark): void {
    visitPage('attendance/overtime', overtimePanel(required: false), $dark)
        ->assertSee('Nadie pide autorizar horas extra')
        ->assertSee('Ir a la política')
        ->assertDontSee('Ana López Garza');
})->with(['light' => false, 'dark' => true]);

it('offers to take the search out when it finds nobody, back to the whole tab', function (): void {
    visitPage('attendance/overtime', overtimePanel().'?search=Zulema')
        ->assertSee('Sin resultados')
        ->click('Quitar la búsqueda')
        ->waitForText('Ana López Garza')
        ->assertNoJavaScriptErrors();
});

it('keeps each day\'s state and verdicts in view beside the menu, without a side scroll, from a tablet to a laptop', function (int $width): void {
    resizeTo(visitPage('attendance/overtime', overtimePanel()), $width, 900)
        ->assertScript('() => [...document.querySelectorAll(\'[data-slot="table-container"]\')].every((box) => box.scrollWidth <= box.clientWidth)', true)
        ->assertScript('() => [...document.querySelectorAll("button")].filter((button) => button.textContent.trim() === "No autorizar").every((button) => button.getBoundingClientRect().right <= document.documentElement.clientWidth)', true);
})->with([768, 1024, 1280, 1350]);

it('lets RH choose every day of the page while the days are cards, from a phone to a laptop', function (bool $mobile, int $width): void {
    $page = visitPage('attendance/overtime', overtimePanel(), mobile: $mobile);
    ($mobile ? $page : resizeTo($page, $width, 900))
        ->click('Elegir todos los días de la página')
        ->assertSee('2 días elegidos')
        ->assertNoJavaScriptErrors();
})->with([
    'phone' => [true, 375],
    'tablet' => [false, 768],
    'laptop' => [false, 1024],
]);
