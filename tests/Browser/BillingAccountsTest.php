<?php

declare(strict_types=1);

use App\Modules\Billing\Enums\Plan;
use App\Modules\Billing\Enums\Profile;
use App\Modules\Billing\Models\AccountCompany;
use App\Modules\Billing\Models\BillingAccount;
use App\Modules\Billing\Models\Subscription;
use App\Modules\Billing\Models\SubscriptionCharge;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;

$looks = [
    'light desktop' => [false, false],
    'dark desktop' => [true, false],
    'light mobile' => [false, true],
    'dark mobile' => [true, true],
];

it('lists who pays what, with the kind of each account and how many companies it pays', function (bool $dark, bool $mobile): void {
    signInAsSuperadmin();
    $consultant = BillingAccount::factory()->consultant()->create(['legal_name' => 'Consultores Asociados S.C.', 'rfc' => 'CAS010101AB1', 'contact_name' => 'Laura Pérez', 'contact_email' => 'laura@consultores.mx']);
    AccountCompany::factory()->count(2)->for($consultant, 'account')->create();
    BillingAccount::factory()->create(['legal_name' => 'Grupo Directo S.A.']);

    visitPage('billing/accounts', '/admin/billing/accounts', $dark, $mobile)
        ->assertSee('Cuentas')
        ->assertSee('Quién paga qué y qué falta por cobrar')
        ->assertSee('Consultores Asociados S.C.')
        ->assertSee('CAS010101AB1')
        ->assertSee('Consultor')
        ->assertSee('Grupo Directo S.A.')
        ->assertSee('Nueva cuenta');
})->with($looks);

it('shows an empty list with its next step', function (): void {
    signInAsSuperadmin();

    visitPage('billing/accounts', '/admin/billing/accounts')
        ->assertSee('Aún no hay cuentas')
        ->assertSee('Crea la cuenta de quien paga');
});

it('shows support the accounts without the button that creates one', function (): void {
    $this->actingAs(support());
    BillingAccount::factory()->create(['legal_name' => 'Grupo Directo S.A.']);

    visitPage('billing/accounts', '/admin/billing/accounts')
        ->assertSee('Grupo Directo S.A.')
        ->assertDontSee('Nueva cuenta');
});

it('creates an account from the list and lands on its page', function (): void {
    signInAsSuperadmin();

    visitPage('billing/accounts', '/admin/billing/accounts')
        ->click('Nueva cuenta')
        ->assertSee('Quien paga por una o varias empresas')
        ->click('Consultor')
        ->fill('legal_name', 'Consultores Nuevos S.C.')
        ->fill('rfc', 'CNU010101AB1')
        ->fill('contact_name', 'Marta Ruiz')
        ->fill('contact_email', 'marta@nuevos.mx')
        ->press('Guardar cuenta')
        ->assertSee('Cuenta creada.')
        ->assertSee('Consultores Nuevos S.C.');

    expect(BillingAccount::query()->sole()->kind->value)->toBe('consultant');
});

it('creates an account with every field filled, its fiscal row side by side without overlapping or leaving the panel', function (int $width): void {
    signInAsSuperadmin();
    // Each field of the fiscal row stays inside the panel and none covers another.
    $fits = <<<'JS'
        () => {
            const panel = document.querySelector('[data-slot="sheet-content"]').getBoundingClientRect();
            const boxes = ['billing-tax_regime', 'billing-postal_code', 'billing-cfdi_use'].map((id) => document.getElementById(id).getBoundingClientRect());
            const inside = boxes.every((box) => box.left >= panel.left && box.right <= panel.right);
            const apart = boxes.every((a, i) => boxes.every((b, j) => i === j || a.right <= b.left || b.right <= a.left || a.bottom <= b.top || b.bottom <= a.top));
            return inside && apart;
        }
        JS;

    visit('/admin/billing/accounts')->resize($width, 900)
        ->click('Nueva cuenta')
        ->click('Consultor')
        ->fill('legal_name', 'Consultores Nuevos S.C.')
        ->fill('rfc', 'CNU010101AB1')
        ->fill('contact_name', 'Marta Ruiz')
        ->fill('#billing-contact_phone', '55 1234 5678')
        ->fill('contact_email', 'marta@nuevos.mx')
        ->click('#billing-tax_regime')
        ->click('[role="option"]:has-text("601 ·")')
        ->fill('postal_code', '06600')
        ->click('#billing-cfdi_use')
        ->click('[role="option"]:has-text("G03 ·")')
        ->assertScript($fits, true)
        ->press('Guardar cuenta')
        ->assertSee('Cuenta creada.')
        ->assertNoJavaScriptErrors();

    expect(BillingAccount::query()->sole())
        ->contact_email->toBe('marta@nuevos.mx')
        ->tax_regime->toBe('601')
        ->postal_code->toBe('06600')
        ->cfdi_use->toBe('G03');
})->with([375, 768, 1350]);

it('shows the whole example of the contact phone in the panel', function (int $width): void {
    signInAsSuperadmin();
    // The example the field shows fits in it: measured with its own font, against its width without padding.
    $fits = <<<'JS'
        () => {
            const input = document.getElementById('billing-contact_phone');
            const style = getComputedStyle(input);
            const context = document.createElement('canvas').getContext('2d');
            context.font = style.font;
            const room = input.clientWidth - parseFloat(style.paddingLeft) - parseFloat(style.paddingRight);
            return input.placeholder !== '' && context.measureText(input.placeholder).width <= room;
        }
        JS;

    visit('/admin/billing/accounts')->resize($width, 900)
        ->click('Nueva cuenta')
        ->assertScript($fits, true);
})->with([375, 768, 1350]);

it('shows an account with the companies it pays, none of them with a plan yet', function (bool $dark, bool $mobile): void {
    signInAsSuperadmin();
    $account = BillingAccount::factory()->consultant()->create(['legal_name' => 'Consultores Asociados S.C.', 'rfc' => 'CAS010101AB1', 'contact_name' => 'Laura Pérez', 'contact_email' => 'laura@consultores.mx']);
    $acme = Tenant::factory()->create(['trade_name' => 'Acme Industrial', 'rfc' => 'ACM010101AB1']);
    WorkCenter::factory()->for($acme)->count(2)->create();
    AccountCompany::factory()->for($account, 'account')->create(['tenant_id' => $acme->id, 'starts_on' => '2026-12-01']);

    visitPage('billing/account', "/admin/billing/accounts/{$account->id}", $dark, $mobile)
        ->assertSee('Consultores Asociados S.C.')
        ->assertSee('Consultor')
        ->assertSee('CAS010101AB1')
        ->assertSee('Editar datos fiscales')
        ->assertSee('Vincular')
        ->assertSee('Acme Industrial')
        ->assertSee('Sin plan asignado')
        ->assertSee('Asignar plan');
})->with($looks);

it('shows an account that pays nothing yet with its next step', function (): void {
    signInAsSuperadmin();
    $account = BillingAccount::factory()->create();

    visitPage('billing/account', "/admin/billing/accounts/{$account->id}")
        ->assertSee('Esta cuenta aún no paga ninguna empresa')
        ->assertSee('Vincula una empresa');
});

it('links a company found by name, and the account then pays it', function (): void {
    signInAsSuperadmin();
    $account = BillingAccount::factory()->create();
    Tenant::factory()->create(['trade_name' => 'Zapatería Libre', 'rfc' => 'ZAP010101AB1']);

    visitPage('billing/account', "/admin/billing/accounts/{$account->id}")
        ->click('[data-slot="empty-state"] [aria-label="Vincular empresa"]')
        ->click('#billing-company_id')
        ->type('[role="combobox"][aria-controls="billing-company_id-options"]', 'zapat')
        ->assertSee('Zapatería Libre · ZAP010101AB1')
        ->keys('[role="combobox"][aria-controls="billing-company_id-options"]', 'Enter')
        ->click('[role="dialog"] button[type="submit"]')
        ->assertSee('Empresa vinculada.')
        ->assertSee('Zapatería Libre')
        ->assertSee('Sin plan asignado');

    expect(AccountCompany::query()->sole()->billing_account_id)->toBe($account->id);
});

it('shows an account with its fiscal data and the way to correct it', function (bool $dark, bool $mobile): void {
    signInAsSuperadmin();
    $account = BillingAccount::factory()->consultant()->create(['legal_name' => 'Consultores Asociados S.C.', 'rfc' => 'CAS010101AB1', 'contact_name' => 'Laura Pérez', 'contact_email' => 'laura@consultores.mx']);

    visitPage('billing/account', "/admin/billing/accounts/{$account->id}", $dark, $mobile)
        ->assertSee('Consultores Asociados S.C.')
        ->assertSee('Consultor')
        ->assertSee('CAS010101AB1')
        ->assertSee('Editar datos fiscales');
})->with($looks);

it('shows a consultant\'s portfolio: each company with its plan and cost, and what the account adds up to', function (bool $dark, bool $mobile): void {
    signInAsSuperadmin();
    $account = BillingAccount::factory()->consultant()->create(['legal_name' => 'Consultores Asociados S.C.']);
    foreach (range(1, 5) as $number) {
        planFor($account, [], Tenant::factory()->create(['trade_name' => "Cliente {$number}"]));
    }

    visitPage('billing/account', "/admin/billing/accounts/{$account->id}", $dark, $mobile)
        ->assertSee('Próximos cargos')
        ->assertSee("\$19,950.00\u{A0}MXN sin IVA")
        ->assertSee("\$23,142.00\u{A0}MXN")
        ->assertSee('Renovación')
        ->assertSee('Cliente 1')
        ->assertSee('Cumplimiento · 100 asientos')
        ->assertSee('$3,990')
        ->click('[aria-label="Acciones de Cliente 1"]')
        ->assertSee('Editar plan');
})->with($looks);

it('shows a company the account pays with its whole name, its plan in at most two lines and its state as a pill, inside the card', function (bool $dark): void {
    signInAsSuperadmin();
    $account = BillingAccount::factory()->create();
    planFor($account, ['plan' => Plan::Integral, 'profile' => Profile::Direct, 'seats' => 300, 'centers' => 3], Tenant::factory()->create(['trade_name' => 'IDHY Ingeniería y Desarrollo Hidráulico S.A. de C.V.']));
    $row = <<<'JS'
        () => {
            const card = document.querySelector('[aria-labelledby="account-companies"]').getBoundingClientRect();
            const name = document.querySelector('[data-test="company-name"]');
            const plan = document.querySelector('[data-test="company-plan"]');
            const lines = Math.round(plan.getBoundingClientRect().height / parseFloat(getComputedStyle(plan).lineHeight));
            const whole = name.scrollWidth <= name.clientWidth && name.scrollHeight <= name.clientHeight;
            const inside = [...document.querySelectorAll('[aria-labelledby="account-companies"] li *')].every((element) => {
                const box = element.getBoundingClientRect();
                return box.width === 0 || (box.left >= card.left && box.right <= card.right);
            });
            const pill = document.querySelector('[aria-labelledby="account-companies"] li [data-slot="badge"]')?.textContent;
            return `${whole} ${lines <= 2} ${inside} ${pill}`;
        }
        JS;

    visitPage('billing/account', "/admin/billing/accounts/{$account->id}", $dark)->resize(1350, 900)
        ->assertSee('IDHY Ingeniería y Desarrollo Hidráulico S.A. de C.V.')
        ->assertScript($row, 'true true true Requiere cotización');
})->with(['light' => false, 'dark' => true]);

it('shows the centers a company may really have, not the ones it contracted below the plan', function (): void {
    signInAsSuperadmin();
    $account = BillingAccount::factory()->consultant()->create();
    planFor($account, ['plan' => Plan::Cumplimiento, 'centers' => 1]);

    visitPage('billing/account', "/admin/billing/accounts/{$account->id}")
        ->assertSee('2 centros')
        ->assertDontSee('1 centro');
});

it('chooses the tax regime and the CFDI use from the SAT catalog', function (): void {
    signInAsSuperadmin();
    $account = BillingAccount::factory()->consultant()->create(['tax_regime' => 'texto libre', 'cfdi_use' => null]);

    visitPage('billing/account', "/admin/billing/accounts/{$account->id}")
        ->click('Editar datos fiscales')
        ->click('#billing-tax_regime')
        ->click('[role="option"]:has-text("601 ·")')
        ->click('#billing-cfdi_use')
        ->click('[role="option"]:has-text("G03 ·")')
        ->press('Guardar')
        ->assertSee('Cuenta actualizada.')
        ->assertNoJavaScriptErrors();

    expect($account->refresh())->tax_regime->toBe('601')->cfdi_use->toBe('G03');
});

it('says why the channel discount applies, or what is missing for it', function (): void {
    signInAsSuperadmin();
    $account = BillingAccount::factory()->consultant()->create();
    foreach (range(1, 2) as $ignored) {
        planFor($account, ['plan' => Plan::Integral, 'profile' => Profile::ChannelIntegral, 'centers' => 3]);
    }

    visitPage('billing/account', "/admin/billing/accounts/{$account->id}")
        ->assertSee('Sin descuento: 2 de las 3 empresas con Integral pagado')
        ->assertSee('$19,800.00');
});

it('shows a company that needs a quotation without an amount', function (): void {
    signInAsSuperadmin();
    $account = BillingAccount::factory()->create();
    planFor($account, ['profile' => Profile::Direct, 'seats' => 150]);

    visitPage('billing/account', "/admin/billing/accounts/{$account->id}")
        ->assertSee('Requiere cotización')
        ->assertSee('1 empresa requiere cotización');
});

it('shows support the portfolio without the buttons that change it', function (): void {
    $this->actingAs(support());
    $account = BillingAccount::factory()->create();
    planFor($account, ['profile' => Profile::Direct]);

    visitPage('billing/account', "/admin/billing/accounts/{$account->id}")
        ->assertSee('$4,900.00')
        ->assertDontSee('Editar plan')
        ->assertDontSee('Vincular empresa')
        ->assertDontSee('Editar datos fiscales');
});

it('names the tools a plan takes away before it is assigned', function (): void {
    signInAsSuperadmin();
    [, $account] = paidCompany('consultant');

    visitPage('billing/account', "/admin/billing/accounts/{$account->id}")
        ->click('Asignar plan')
        ->click('[name="profile"][value="channel_compliance"]')
        ->assertSee('Asistencia, Vacaciones, Organigrama, Compensación, Gastos')
        ->assertSee('Asignar y quitar 5 herramientas');
});

it('says what a plan takes away in a warning of its own, with an icon, apart from the price', function (): void {
    signInAsSuperadmin();
    [, $account] = paidCompany('consultant');

    visit("/admin/billing/accounts/{$account->id}")
        ->click('Asignar plan')
        ->click('[name="profile"][value="channel_compliance"]')
        ->assertSee('Asistencia, Vacaciones, Organigrama, Compensación')
        ->assertScript(<<<'JS'
            () => {
                const note = document.querySelector('[data-test="plan-modules-removed"]');
                const probe = Object.assign(document.createElement('div'), {});
                probe.style.backgroundColor = 'var(--warning)';
                document.body.append(probe);
                const warning = getComputedStyle(probe).backgroundColor;
                probe.remove();
                return note.querySelector('svg') !== null && getComputedStyle(note).backgroundColor === warning && note.textContent.includes('Se quitan');
            }
            JS, true);
});

it('shows the next amount before saving a plan, and saves it', function (): void {
    signInAsSuperadmin();
    [$tenant, $account] = paidCompany('consultant');
    $tenant->update(['trade_name' => 'Cliente Nuevo']);

    visitPage('billing/account', "/admin/billing/accounts/{$account->id}")
        ->assertSee('Sin plan asignado')
        ->click('Asignar plan')
        ->assertSee('Las herramientas pasan a ser las del plan.')
        ->click('[name="profile"][value="channel_compliance"]')
        ->fill('seats', '50')
        ->assertSee('Banda de canal hasta 50 personas: $2,490.00')
        ->fill('seats', '100')
        ->assertSee('Banda de canal hasta 100 personas: $3,990.00')
        // The lines of the quote are not a table: the block says once which currency they are in.
        ->assertSee('Importes en pesos mexicanos (MXN).')
        ->assertSee('IVA')
        ->press('Asignar y quitar 5 herramientas')
        ->assertSee('Plan asignado.')
        ->assertSee('Cumplimiento · 100 asientos')
        ->assertSee('$3,990');

    expect(Subscription::query()->sole())->seats->toBe(100);
});

it('shows $2,490 to $3,990 when a channel company goes from 50 to 51 people, before it is saved', function (): void {
    signInAsSuperadmin();
    [$tenant, $account] = paidCompany('consultant');
    Subscription::factory()->create(['tenant_id' => $tenant->id, 'plan' => Plan::Cumplimiento, 'profile' => Profile::ChannelCompliance, 'seats' => 50, 'centers' => 2]);

    visitPage('billing/account', "/admin/billing/accounts/{$account->id}")
        ->click('[data-slot="row-menu"]')
        ->click('Editar plan')
        ->assertSee('Banda de canal hasta 50 personas: $2,490.00')
        ->fill('seats', '51')
        ->assertSee("De \$2,490.00\u{A0}MXN a \$3,990.00\u{A0}MXN al mes");

    expect(Subscription::query()->sole()->seats)->toBe(50);
});

it('asks for a quotation in the preview above the limit, and refuses a channel rate on a direct account', function (): void {
    signInAsSuperadmin();
    [, $account] = paidCompany('direct');

    visitPage('billing/account', "/admin/billing/accounts/{$account->id}")
        ->click('Asignar plan')
        ->assertDontSee('Canal Cumplimiento')
        ->fill('seats', '101')
        ->assertSee('Más de 100 personas: requiere cotización')
        ->assertSee('Pon un precio negociado para fijar el importe.');
});

it('shows the extra charges of the account with who approved each', function (bool $dark, bool $mobile): void {
    signInAsSuperadmin();
    [$tenant, $account] = paidCompany();
    $tenant->update(['trade_name' => 'Cliente Nuevo']);
    $subscription = Subscription::factory()->create(['tenant_id' => $tenant->id, 'profile' => Profile::Direct]);
    SubscriptionCharge::factory()->for($subscription)->create(['tenant_id' => $tenant->id, 'description' => 'Implementación', 'amount_cents' => 1_250_000, 'charge_on' => '2026-12-15']);
    SubscriptionCharge::factory()->recurring()->for($subscription)->create(['tenant_id' => $tenant->id, 'description' => 'Acompañamiento', 'amount_cents' => 150_050, 'charge_on' => '2026-12-01', 'ends_on' => '2027-05-31']);

    visitPage('billing/account', "/admin/billing/accounts/{$account->id}", $dark, $mobile)
        ->assertSee('Cargos extra')
        ->assertSee('Implementación')
        ->assertSee('$12,500.00')
        ->assertSee('Desde 15 dic 2026')
        ->assertSee('Acompañamiento')
        ->assertSee('$1,500.50')
        ->assertSee('1 dic 2026 al 31 may 2027')
        ->assertSee('Recurrente')
        ->assertSee('Una sola vez')
        ->assertSee('Agregar cargo');
})->with($looks);

it('adds a charge to a company with a plan, and lists it', function (): void {
    signInAsSuperadmin();
    [$tenant, $account] = paidCompany();
    Subscription::factory()->create(['tenant_id' => $tenant->id, 'profile' => Profile::Direct]);

    visitPage('billing/account', "/admin/billing/accounts/{$account->id}")
        ->click('Agregar cargo')
        ->assertSee('Queda a tu nombre como quien lo aprobó.')
        ->click('[name="kind"][value="recurring"]')
        ->assertSee('Termina el (opcional)')
        ->fill('description', 'Acompañamiento')
        ->fill('scope', 'Una sesión al mes')
        ->fill('amount', '1500')
        ->press('Guardar cargo')
        ->assertSee('Cargo agregado.')
        ->assertSee('Una sesión al mes')
        ->assertSee('$1,500.00');

    expect(SubscriptionCharge::query()->sole())->amount_cents->toBe(150_000);
});

it('asks which company an action of the page is for when the account pays more than one', function (): void {
    signInAsSuperadmin();
    $account = BillingAccount::factory()->consultant()->create();
    planFor($account, [], Tenant::factory()->create(['trade_name' => 'Cliente Uno']));
    planFor($account, [], Tenant::factory()->create(['trade_name' => 'Cliente Dos']));

    visitPage('billing/account', "/admin/billing/accounts/{$account->id}")
        ->click('Agregar cargo')
        ->assertSee('Elige la empresa')
        ->click('#billing-pick-company')
        ->click('[role="option"]:has-text("Cliente Dos")')
        ->press('Continuar')
        ->assertSee('Agregar cargo · Cliente Dos');
});

it('does not offer a charge to a company with no plan', function (): void {
    signInAsSuperadmin();
    [, $account] = paidCompany();

    visitPage('billing/account', "/admin/billing/accounts/{$account->id}")
        ->assertSee('Asignar plan')
        ->assertDontSee('Agregar cargo');
});

it('moves a company to another account after showing what it would do, and keeps the history on both', function (): void {
    signInAsSuperadmin();
    [$tenant, $from] = paidCompany('consultant');
    $tenant->update(['trade_name' => 'Cliente Movido']);
    $to = BillingAccount::factory()->create(['legal_name' => 'Grupo Directo Destino S.A.', 'rfc' => 'GDD010101AB1']);

    visitPage('billing/account', "/admin/billing/accounts/{$from->id}")
        ->click('Transferir una empresa a otra cuenta…')
        ->assertSee('La empresa conserva su plan y su gente conserva su acceso')
        ->click('#transfer-to_account')
        ->type('[role="combobox"][aria-controls="transfer-to_account-options"]', 'destino')
        ->assertSee('Grupo Directo Destino S.A. · GDD010101AB1')
        ->keys('[role="combobox"][aria-controls="transfer-to_account-options"]', 'Enter')
        ->fill('reason', 'Contrata directo')
        ->assertSee('Pasa de')
        ->assertSee('Trasladar una empresa no da ni quita acceso a nadie')
        ->press('Trasladar empresa')
        ->assertSee('Empresa trasladada.')
        ->assertSee('Cliente Movido')
        ->assertSee('Antes la pagaba');

    visitPage('billing/account', "/admin/billing/accounts/{$from->id}")
        ->assertSee('Traslados')
        ->assertSee('Salió hacia Grupo Directo Destino S.A.')
        ->assertSee('Contrata directo');
});
