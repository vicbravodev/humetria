<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\TenantMembership;
use Pest\Browser\Api\AwaitableWebpage;

$looks = [
    'light desktop' => [false, false],
    'dark desktop' => [true, false],
    'light mobile' => [false, true],
    'dark mobile' => [true, true],
];

it('tells a person without companies to contact the administrator, and lets them sign out', function (bool $dark, bool $mobile): void {
    $this->actingAs(User::factory()->create());

    visitPage('tenancy/companies', '/admin', $dark, $mobile)
        ->assertSee('Aún no tienes acceso a ninguna empresa. Contacta al administrador de Humetría.')
        // With nothing to choose, the page does not promise a choice.
        ->assertDontSee('Elige una empresa')
        ->assertSee('Cerrar sesión');
})->with($looks);

it('lists the companies of a person with several, the blocked one with its status', function (bool $dark, bool $mobile): void {
    $user = User::factory()->create();
    TenantMembership::factory()->for(Tenant::factory()->create(['trade_name' => 'Acme Industrial', 'slug' => 'acme']))->for($user)->create();
    TenantMembership::factory()->for(Tenant::factory()->suspended()->create(['trade_name' => 'Beta Foods', 'slug' => 'beta']))->for($user)->create();
    $this->actingAs($user);

    // C2 of the rediseño v2: one card with a row per company, as the panel lists its centers.
    visitPage('tenancy/companies', '/admin', $dark, $mobile)
        ->assertSee('Elige una empresa')
        ->assertSeeIn('[aria-labelledby="companies"] li:first-child', 'Acme Industrial')
        ->assertSeeIn('[aria-labelledby="companies"] li:first-child', 'Sin iniciar')
        ->assertSeeIn('[aria-labelledby="companies"] li:last-child', 'Beta Foods')
        ->assertSeeIn('[aria-labelledby="companies"] li:last-child', 'Suspendida')
        ->assertScript('() => Array.from(document.querySelectorAll(\'[aria-labelledby="companies"] li\')).filter((row) => row.scrollWidth > row.clientWidth).length', 0);
})->with($looks);

it('opens the company that was chosen from the list', function (): void {
    $user = User::factory()->create();
    TenantMembership::factory()->for(Tenant::factory()->create(['trade_name' => 'Acme Industrial', 'slug' => 'acme']))->for($user)->create();
    TenantMembership::factory()->for(Tenant::factory()->create(['trade_name' => 'Beta Foods', 'slug' => 'beta']))->for($user)->create();
    $this->actingAs($user);

    visit('/admin')
        ->click('Beta Foods')
        ->assertScript(pathBecomes('/admin/beta'), true)
        ->assertPathIs('/admin/beta');
});

it('switches from one company to another from the sidebar', function (bool $dark): void {
    $user = User::factory()->create();
    TenantMembership::factory()->for(Tenant::factory()->create(['trade_name' => 'Acme Industrial', 'slug' => 'acme']))->for($user)->create();
    TenantMembership::factory()->for(Tenant::factory()->create(['trade_name' => 'Beta Foods', 'slug' => 'beta']))->for($user)->create();
    $this->actingAs($user);

    visitPage('dashboard', '/admin/acme', $dark, reach: fn (AwaitableWebpage $page) => $page
        ->assertSeeIn('[data-test="tenant-switcher"]', 'Acme Industrial')
        ->click('[data-test="tenant-switcher"]')
        ->click('Beta Foods')
        ->assertScript(pathBecomes('/admin/beta'), true)
        ->assertPathIs('/admin/beta'))
        ->assertSeeIn('[data-test="tenant-switcher"]', 'Beta Foods')
        // The sidebar's Panel now belongs to the company that was chosen.
        ->assertScript('() => document.querySelector(\'[data-sidebar="menu-button"][data-active="true"]\').getAttribute("href")', '/admin/beta');
})->with(['light' => false, 'dark' => true]);

it('shows the only company as plain text, with no menu', function (): void {
    $user = User::factory()->create();
    TenantMembership::factory()->for(Tenant::factory()->create(['trade_name' => 'Acme Industrial', 'slug' => 'acme']))->for($user)->create();
    $this->actingAs($user);

    visitPage('dashboard', '/admin/acme')
        ->assertSeeIn('[data-test="tenant-switcher"]', 'Acme Industrial')
        ->assertMissing('button[data-test="tenant-switcher"]');
});

it('says how many days of trial a company has left next to its name', function (): void {
    $user = User::factory()->create();
    TenantMembership::factory()->for(Tenant::factory()->inTrial(now()->subDays(10))->create(['trade_name' => 'Acme Industrial', 'slug' => 'acme']))->for($user)->create();
    $this->actingAs($user);

    visitPage('dashboard', '/admin/acme')
        ->assertSeeIn('[data-test="tenant-switcher"]', 'Acme Industrial')
        ->assertSeeIn('[data-test="tenant-switcher"]', 'Prueba · quedan 4 días');
});

it('shows the whole trial label in the switcher, not cut short', function (): void {
    $user = User::factory()->create();
    TenantMembership::factory()->for(Tenant::factory()->inTrial(now())->create(['trade_name' => 'Acme Industrial', 'slug' => 'acme']))->for($user)->create();
    TenantMembership::factory()->for(Tenant::factory()->create(['trade_name' => 'Beta Servicios', 'slug' => 'beta']))->for($user)->create();
    $this->actingAs($user);

    // The longest label ("quedan 14 días"), in the switcher with a menu: the one that leaves the least room.
    visitPage('dashboard', '/admin/acme')
        ->assertSeeIn('[data-test="tenant-switcher"]', 'Prueba · quedan 14 días')
        ->assertScript('() => { const labels = [...'.SWITCHER.'.querySelectorAll("span")].filter((span) => span.textContent === "Prueba · quedan 14 días"); return labels.length === 1 && labels[0].scrollWidth <= labels[0].clientWidth; }');
});

it('shows no trial label for a company that is not in trial', function (): void {
    $user = User::factory()->create();
    TenantMembership::factory()->for(Tenant::factory()->activeUntil(now()->addMonth())->create(['trade_name' => 'Acme Industrial', 'slug' => 'acme']))->for($user)->create();
    $this->actingAs($user);

    visitPage('dashboard', '/admin/acme')
        ->assertSeeIn('[data-test="tenant-switcher"]', 'Acme Industrial')
        ->assertDontSeeIn('[data-test="tenant-switcher"]', 'Prueba');
});

const SWITCHER = 'document.querySelector(\'[data-test="tenant-switcher"]\')';

it('folds the switcher to its icon, keeping its name for screen readers', function (): void {
    $user = User::factory()->create();
    TenantMembership::factory()->for(Tenant::factory()->inTrial(now()->subDays(10))->create(['trade_name' => 'Acme Industrial Con Un Nombre Muy Largo', 'slug' => 'acme']))->for($user)->create();
    TenantMembership::factory()->for(Tenant::factory()->create(['trade_name' => 'Beta Foods', 'slug' => 'beta']))->for($user)->create();
    $this->actingAs($user);

    accessible(visitPage('dashboard', '/admin/acme')
        ->click('[data-sidebar="trigger"]')
        ->assertScript('() => Promise.all(document.getAnimations().map((a) => a.finished)).then(() => true)')
        ->assertScript('() => { const box = '.SWITCHER.'.getBoundingClientRect(); return box.width >= 44 && box.width < 56 && '.SWITCHER.'.scrollWidth <= box.width; }')
        // Folded, the text leaves the screen but not the accessibility tree: the trigger is still named by company and trial.
        ->assertScript('() => '.SWITCHER.'.innerText.includes("Acme Industrial Con Un Nombre Muy Largo") && '.SWITCHER.'.innerText.includes("Prueba · quedan 4 días")'), 1);
});

it('folds the plain-text switcher without losing the name or overflowing', function (): void {
    $user = User::factory()->create();
    TenantMembership::factory()->for(Tenant::factory()->create(['trade_name' => 'Acme Industrial', 'slug' => 'acme']))->for($user)->create();
    $this->actingAs($user);

    accessible(visitPage('dashboard', '/admin/acme')
        ->click('[data-sidebar="trigger"]')
        ->assertScript('() => Promise.all(document.getAnimations().map((a) => a.finished)).then(() => true)')
        ->assertScript('() => { const box = '.SWITCHER.'.getBoundingClientRect(); return box.width <= 1 && box.height <= 1; }')
        // Off screen, not display: none, so the name stays in the accessibility tree.
        ->assertScript('() => getComputedStyle('.SWITCHER.').display !== "none" && '.SWITCHER.'.textContent.includes("Acme Industrial")'), 1);
});

it('tells a person with one suspended company so, with no way to switch', function (bool $dark, bool $mobile): void {
    $user = User::factory()->create();
    TenantMembership::factory()->for(Tenant::factory()->suspended()->create(['trade_name' => 'Acme Industrial', 'slug' => 'acme']))->for($user)->create();
    $this->actingAs($user);

    visitPage('tenancy/blocked', '/admin/acme', $dark, $mobile)
        ->assertSee('El acceso a Acme Industrial está en pausa')
        ->assertSee('Para reactivarlo, contacta al administrador de Humetría.')
        ->assertSee('Cerrar sesión')
        ->assertDontSee('Cambiar de empresa')
        // Nothing to close it with: it is not a notice but a lock.
        ->assertMissing('[data-test="tenant-blocked-dialog"] > button');
})->with($looks);

it('offers a person with several companies to move to another', function (bool $dark, bool $mobile): void {
    $user = User::factory()->create();
    TenantMembership::factory()->for(Tenant::factory()->suspended()->create(['trade_name' => 'Acme Industrial', 'slug' => 'acme']))->for($user)->create();
    TenantMembership::factory()->for(Tenant::factory()->create(['trade_name' => 'Beta Foods', 'slug' => 'beta']))->for($user)->create();
    $this->actingAs($user);

    visitPage('tenancy/blocked', '/admin/acme', $dark, $mobile)
        ->assertSee('El acceso a Acme Industrial está en pausa')
        ->assertSee('Cambiar de empresa')
        ->assertSee('Cerrar sesión');
})->with($looks);

it('does not let Escape close the blocked modal', function (): void {
    $user = User::factory()->create();
    TenantMembership::factory()->for(Tenant::factory()->suspended()->create(['trade_name' => 'Acme Industrial', 'slug' => 'acme']))->for($user)->create();
    $this->actingAs($user);

    visit('/admin/acme')
        ->assertSee('El acceso a Acme Industrial está en pausa')
        ->keys('[data-test="tenant-blocked-dialog"]', 'Escape')
        // Let a closing animation, if there were one, finish before looking.
        ->assertScript('() => Promise.all(document.getAnimations().filter((a) => a.effect?.getTiming().iterations !== Infinity).map((a) => a.finished)).then(() => true)')
        ->assertPresent('[data-test="tenant-blocked-dialog"]')
        ->assertSee('El acceso a Acme Industrial está en pausa');
});

it('takes a person with several companies from the blocked one to the list', function (): void {
    $user = User::factory()->create();
    TenantMembership::factory()->for(Tenant::factory()->suspended()->create(['slug' => 'acme']))->for($user)->create();
    TenantMembership::factory()->for(Tenant::factory()->create(['slug' => 'beta']))->for($user)->create();
    $this->actingAs($user);

    visit('/admin/acme')
        ->click('Cambiar de empresa')
        ->assertScript(pathBecomes('/admin'), true)
        ->assertPathIs('/admin');
});

it('lets an impersonating superadmin close the block modal and use the panel', function (bool $dark, bool $mobile): void {
    $this->actingAs(superadmin());
    $tenant = Tenant::factory()->suspended()->create(['trade_name' => 'Acme Industrial', 'slug' => 'acme']);
    TenantMembership::factory()->for($tenant)->for(User::factory()->create(['name' => 'Ana Pérez']))->create();

    visitPage('dashboard', '/admin/companies', $dark, $mobile, fn (AwaitableWebpage $page) => $page
        ->click('@tenant-actions')->click('Entrar como soporte')->type('#support-reason', 'Revisar una invitación rebotada')->click('[role="dialog"] button[type="submit"]')
        ->assertScript(pathBecomes('/admin/acme'), true)
        ->assertPathIs('/admin/acme')
        ->assertSee('El acceso a Acme Industrial está en pausa'))
        // Not a lock for them: it has its close button, and closing it leaves the panel to work in.
        ->click('[data-test="tenant-blocked-dialog"] > button')
        ->assertScript('() => Promise.all(document.getAnimations().filter((a) => a.effect?.getTiming().iterations !== Infinity).map((a) => a.finished)).then(() => true)')
        ->assertMissing('[data-test="tenant-blocked-dialog"]')
        ->assertSee('Estás viendo Humetría como Ana Pérez')
        ->assertNoJavaScriptErrors();
})->with($looks);

it('offers an impersonating superadmin the way out of the impersonation, not the owner\'s sign-out', function (): void {
    $this->actingAs(superadmin());
    $tenant = Tenant::factory()->suspended()->create(['trade_name' => 'Acme Industrial', 'slug' => 'acme']);
    TenantMembership::factory()->for($tenant)->for(User::factory()->create(['name' => 'Ana Pérez']))->create();

    visit('/admin/companies')
        ->click('@tenant-actions')->click('Entrar como soporte')->type('#support-reason', 'Revisar una invitación rebotada')->click('[role="dialog"] button[type="submit"]')
        ->assertSee('El acceso a Acme Industrial está en pausa')
        ->assertDontSeeIn('[data-test="tenant-blocked-dialog"]', 'Cerrar sesión')
        ->click('[data-test="tenant-blocked-dialog"] [data-test="stop-impersonation"]')
        ->assertScript(pathBecomes('/admin/companies'), true)
        ->assertPathIs('/admin/companies')
        ->assertDontSee('Estás viendo Humetría como Ana Pérez')
        ->assertNoJavaScriptErrors();
});

it('lets the closed block modal stay closed while moving through the panel', function (): void {
    $this->actingAs(superadmin());
    $tenant = Tenant::factory()->suspended()->create(['trade_name' => 'Acme Industrial', 'slug' => 'acme']);
    TenantMembership::factory()->for($tenant)->for(User::factory()->create())->create();

    visit('/admin/companies')
        ->click('@tenant-actions')->click('Entrar como soporte')->type('#support-reason', 'Revisar una invitación rebotada')->click('[role="dialog"] button[type="submit"]')
        ->click('[data-test="tenant-blocked-dialog"] > button')
        ->click('[data-sidebar="menu-button"][data-active="true"]')
        ->assertScript(pathBecomes('/admin/acme'), true)
        ->assertPathIs('/admin/acme')
        ->assertMissing('[data-test="tenant-blocked-dialog"]');
});

it('tells the members of a read-only company why nothing can be changed and whom to ask, in the frame of every page', function (bool $dark, bool $mobile): void {
    $tenant = Tenant::factory()->readOnly()->create(['slug' => 'solo-lectura']);
    $this->actingAs(ownerOf($tenant));

    visitPage('dashboard', '/admin/solo-lectura', $dark, $mobile)
        ->assertSeeIn('[data-slot="company-read-only-notice"]', 'Tu empresa está en solo lectura')
        ->assertSeeIn('[data-slot="company-read-only-notice"]', 'Contacta al administrador de Humetría');
})->with($looks);

it('lines the content of the panel up with the read-only notice above it', function (): void {
    $tenant = Tenant::factory()->readOnly()->create(['slug' => 'solo-lectura']);
    $this->actingAs(ownerOf($tenant));

    visit('/admin/solo-lectura')->resize(1440, 900)
        ->assertSee('Tu empresa está en solo lectura')
        ->assertScript('() => document.querySelector("h1").getBoundingClientRect().left - document.querySelector(\'[data-slot="company-read-only-notice"] [data-slot="notice"]\').getBoundingClientRect().left', 0);
});

it('shows no read-only notice in a company that works', function (): void {
    $this->actingAs(ownerOf(Tenant::factory()->create(['slug' => 'activa'])));

    visitPage('dashboard', '/admin/activa')
        ->assertScript('() => document.querySelector(\'[data-slot="company-read-only-notice"]\') === null', true);
});

it('shows the owner the plan, what the company uses and its tools', function (bool $dark, bool $mobile): void {
    $tenant = Tenant::factory()->create(['trade_name' => 'Acme Industrial', 'slug' => 'acme']);
    $this->actingAs(memberOf($tenant, App\Modules\Tenancy\Enums\TenantRole::Owner));
    App\Modules\Billing\Models\Subscription::factory()->create(['tenant_id' => $tenant->id, 'seats' => 50, 'centers' => 2, 'starts_on' => '2026-11-01', 'renews_on' => '2026-12-01']);
    resolve(App\Modules\Tenancy\Contracts\CompanyLimits::class)->sync($tenant->id, ['seats' => 50, 'centers' => 2]);
    resolve(App\Modules\Tenancy\Contracts\CompanyModules::class)->syncPlan($tenant->id, ['nom035', 'attendance'], Carbon\CarbonImmutable::parse('2026-11-01'));

    visitPage('tenancy/plan', '/admin/acme/plan', $dark, $mobile)
        ->assertSee('Plan y uso')
        ->assertSee('Plan Cumplimiento')
        ->assertSee('se renueva el 1 dic 2026')
        ->assertSee('Centros de trabajo')
        ->assertSee('de 50')
        ->assertSee('NOM-035')
        ->assertSee('Incluida')
        ->assertSee('No incluida');
})->with($looks);

it("gathers the company's settings in one menu, from any of them", function (bool $dark, bool $mobile): void {
    $tenant = Tenant::factory()->create(['trade_name' => 'Acme Industrial', 'slug' => 'acme']);
    $this->actingAs(memberOf($tenant, App\Modules\Tenancy\Enums\TenantRole::Owner));
    resolve(App\Modules\Tenancy\Contracts\CompanyModules::class)->syncPlan($tenant->id, ['nom035', 'attendance'], Carbon\CarbonImmutable::parse('2026-11-01'));

    visitPage('tenancy/settings-tools', '/admin/acme/settings/tools', $dark, $mobile)
        ->assertSee('Por herramienta')
        ->assertSee('Usuarios')
        ->assertSee('Roles y permisos')
        ->assertSee('Inicio de sesión único')
        ->assertSee('Canales de comunicación')
        ->assertSee('Privacidad de resultados')
        ->assertSee('Asistencia')
        ->assertSee('Puesta en marcha')
        ->assertDontSee('Vacaciones');
})->with($looks);

it('says the company has no plan yet', function (bool $dark): void {
    $tenant = Tenant::factory()->create(['trade_name' => 'Acme Industrial', 'slug' => 'acme']);
    $this->actingAs(memberOf($tenant, App\Modules\Tenancy\Enums\TenantRole::Owner));

    visitPage('tenancy/plan', '/admin/acme/plan', $dark)
        ->assertSee('Tu empresa aún no tiene un plan asignado');
})->with(['light' => false, 'dark' => true]);

it('shows the owner the minimum per group, and warns honestly when it goes under the recommended one', function (bool $dark, bool $mobile): void {
    $tenant = Tenant::factory()->create(['trade_name' => 'Acme Industrial', 'slug' => 'acme']);
    $this->actingAs(memberOf($tenant, App\Modules\Tenancy\Enums\TenantRole::Owner));

    visitPage('tenancy/privacy', '/admin/acme/privacy', $dark, $mobile)
        ->assertSee('Privacidad de los resultados')
        ->assertSee('Mínimo de personas por grupo')
        ->assertSee('Valor recomendado')
        ->assertSee('Lo ya lanzado no cambia')
        ->assertValue('#min-group', '5')
        ->click('[aria-label="Bajar mínimo de personas por grupo"]')
        ->assertSee('Con grupos de 4 personas es más fácil adivinar quién respondió qué.')
        ->fill('#min-group', '1')
        ->assertSee('Sin mínimo, el resultado de un grupo de una persona mostrará su respuesta');
})->with($looks);

it('shows the company\'s legal data and the registration each center uses', function (bool $dark, bool $mobile): void {
    $tenant = Tenant::factory()->create(['trade_name' => 'Acme Industrial', 'slug' => 'acme', 'employer_registration' => 'Y5412345101']);
    App\Modules\Tenancy\Models\WorkCenter::factory()->for($tenant)->create(['name' => 'Planta Apodaca']);
    $this->actingAs(memberOf($tenant, App\Modules\Tenancy\Enums\TenantRole::Owner));

    visitPage('tenancy/legal', '/admin/acme/legal', $dark, $mobile)
        ->assertSee('Datos legales de la empresa')
        ->assertSee('Razón social y RFC')
        ->assertValue('#legal-employer_registration', 'Y54-12345-10-1')
        ->assertSee('Planta Apodaca')
        ->assertSee('De la empresa');
})->with($looks);

it('links «Privacidad de los resultados» from the owner\'s Configuración only', function (): void {
    $tenant = Tenant::factory()->create(['slug' => 'acme']);
    $this->actingAs(memberOf($tenant, App\Modules\Tenancy\Enums\TenantRole::Owner));

    visit('/admin/acme')->click('[data-sidebar="group-label"] >> text=Empresa')->click('Configuración')->click('Privacidad de resultados')->assertPathIs('/admin/acme/privacy');

    $this->actingAs(memberOf($tenant, App\Modules\Tenancy\Enums\TenantRole::Hr));

    visit('/admin/acme')->assertDontSee('Privacidad');
});

it('links «Plan y uso» from the owner\'s Configuración only', function (): void {
    $tenant = Tenant::factory()->create(['slug' => 'acme']);
    $this->actingAs(memberOf($tenant, App\Modules\Tenancy\Enums\TenantRole::Owner));

    visit('/admin/acme')->click('[data-sidebar="group-label"] >> text=Empresa')->click('Configuración')->click('Plan y uso')->assertPathIs('/admin/acme/plan');

    $this->actingAs(memberOf($tenant, App\Modules\Tenancy\Enums\TenantRole::Hr));

    visit('/admin/acme')->assertDontSee('Plan y uso');
});

it('tells a person with nothing to open in the company whom to ask', function (bool $dark, bool $mobile): void {
    // The Comisión of a company that has none of its tools: nothing to open, so it lands on the page without access.
    $tenant = Tenant::factory()->create(['trade_name' => 'Acme Industrial', 'slug' => 'acme']);
    resolve(App\Modules\Tenancy\Contracts\CompanyModules::class)->syncPlan($tenant->id, ['vacations'], now(config('app.display_timezone'))->toImmutable());
    ownerOf($tenant)->forceFill(['name' => 'Rita Dueña'])->save();
    $this->actingAs(memberOf($tenant, App\Modules\Tenancy\Enums\TenantRole::Committee));

    visitPage('tenancy/no-access', '/admin/acme', $dark, $mobile)
        ->assertSee('Aún no tienes acceso')
        ->assertSee('Rita Dueña');
})->with($looks);
