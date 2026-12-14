<?php

declare(strict_types=1);

use App\Modules\Expenses\Enums\PaidWith;
use App\Modules\Expenses\Enums\RequestKind;
use App\Modules\Expenses\Enums\RequestStatus;
use App\Modules\Expenses\Enums\SatStatus;
use App\Modules\Expenses\Models\ExpenseCategory;
use App\Modules\Expenses\Models\ExpenseCenter;
use App\Modules\Expenses\Models\ExpenseDraft;
use App\Modules\Expenses\Models\ExpenseLine;
use App\Modules\Expenses\Models\ExpensePolicy;
use App\Modules\Expenses\Models\ExpensePolicyCap;
use App\Modules\Expenses\Models\ExpenseRequest;
use App\Modules\Organization\Models\Employee;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

// Light and dark, on a desktop and on a phone.
$looks = [
    'light' => [false, false],
    'dark' => [true, false],
    'light, phone' => [false, true],
    'dark, phone' => [true, true],
];

/**
 * Ana, who reports to Beto in an office with Gastos on, on a Monday at noon in Mexico City, with two categories in use.
 *
 * @return array{ana: Employee, boss: Employee, hotel: ExpenseCategory, url: string, enter: Closure}
 */
function expensesPortal(string $landsOn = 'Mis gastos'): array
{
    test()->travelTo('2026-11-02 18:00:00');
    Queue::fake();
    $tenant = Tenant::factory()->create(['slug' => 'acme', 'trade_name' => 'Autopartes Demo']);
    $office = WorkCenter::factory()->for($tenant)->create();
    ExpenseCenter::factory()->create(['tenant_id' => $tenant->id, 'work_center_id' => $office->id]);
    $boss = Employee::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Beto Ruiz', 'work_center_id' => $office->id]);
    $ana = Employee::factory()->reportingTo($boss)->create(['name' => 'Ana Solís', 'work_center_id' => $office->id]);
    $hotel = ExpenseCategory::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Hospedaje']);
    ExpenseCategory::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Alimentos']);
    workIn($tenant);

    // Asking for an advance takes a recent proof: she enters with a link and proves it is her with a code.
    return ['ana' => $ana, 'boss' => $boss, 'hotel' => $hotel, 'url' => '/me/acme/expenses', 'enter' => enteringProvedTo($ana->id, $landsOn)];
}

it('shows a person what they asked for', function (bool $dark, bool $mobile): void {
    $portal = expensesPortal();
    ExpenseRequest::factory()->create(['tenant_id' => $portal['ana']->tenant_id, 'employee_id' => $portal['ana']->id, 'approver_employee_id' => $portal['boss']->id, 'amount_cents' => 4_200_50]);

    visitPage('expenses/portal', $portal['url'], $dark, $mobile, $portal['enter'])
        ->assertSee('Mis gastos')
        ->assertNotPresent('[data-sidebar="sidebar"]')
        ->assertSeeIn('section[aria-labelledby="expense-requests"] li a', 'Anticipo · Visita a la planta de Monterrey')
        ->assertSeeIn('section[aria-labelledby="expense-requests"] li a', '$4,200.50 MXN')
        ->assertSeeIn('section[aria-labelledby="expense-requests"]', 'Con su jefe')
        ->assertSeeIn('section[aria-labelledby="expense-requests"]', '9 al 11 nov 2026')
        // Each row is a target of 56 px at least, as the rows of an app.
        ->assertScript("Math.round(document.querySelector('section[aria-labelledby=\"expense-requests\"] li a').getBoundingClientRect().height) >= 56", true)
        ->assertNotPresent('section[aria-labelledby="expense-attention"]')
        ->assertSee('Pedir anticipo')
        ->assertDontSee('Enviar solicitud')
        // With nothing kept to ask for later, no «Pedir reembolso» at the foot.
        ->assertDontSee('Pedir reembolso')
        ->assertNoJavaScriptErrors()
        ->assertScript(cspViolations(), '[]');
})->with($looks);

it('puts first the advance the person has to prove, how much of it they proved and the days left, the whole card the way to it', function (bool $dark, bool $mobile): void {
    $portal = expensesPortal();
    $advance = ExpenseRequest::factory()->status(RequestStatus::Released)->create(['tenant_id' => $portal['ana']->tenant_id, 'employee_id' => $portal['ana']->id, 'reason' => 'Expo Industrial Monterrey', 'amount_cents' => 12_000_00, 'released_cents' => 12_000_00, 'proof_due_on' => '2026-11-06']);
    ExpenseLine::factory()->actual()->create(['tenant_id' => $advance->tenant_id, 'request_id' => $advance->id, 'category_id' => $portal['hotel']->id, 'amount_cents' => 7_968_28, 'photo_path' => 'receipts/hotel.jpg']);

    visitPage('expenses/portal', $portal['url'], $dark, $mobile, $portal['enter'])
        ->assertSeeIn('section[aria-labelledby="expense-attention"]', 'Necesita su atención')
        ->assertSeeIn('section[aria-labelledby="expense-attention"] a', 'Comprobar anticipo')
        ->assertSeeIn('section[aria-labelledby="expense-attention"] a', 'Faltan 4 días')
        ->assertSeeIn('section[aria-labelledby="expense-attention"] a', 'Expo Industrial Monterrey · 9 al 11 nov 2026')
        ->assertSeeIn('section[aria-labelledby="expense-attention"] a', 'Comprobado $7,968.28 de $12,000.00')
        ->assertPresent('section[aria-labelledby="expense-attention"] a [role="img"][aria-label="Comprobado $7,968.28 de $12,000.00"]')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth', true)
        ->assertNoJavaScriptErrors()
        ->assertScript(cspViolations(), '[]')
        ->click('section[aria-labelledby="expense-attention"] a')
        ->assertPathIs("{$portal['url']}/requests/{$advance->id}");
})->with($looks);

it('tells a person with no requests yet how to ask', function (): void {
    visitPage('expenses/portal', ($portal = expensesPortal())['url'], reach: $portal['enter'])
        ->assertSee('Aún no ha pedido nada.');
});

it('shows a request with its lines and who has it', function (bool $dark, bool $mobile): void {
    $portal = expensesPortal('Lo que estimó');
    $request = ExpenseRequest::factory()->create(['tenant_id' => $portal['ana']->tenant_id, 'employee_id' => $portal['ana']->id, 'approver_employee_id' => $portal['boss']->id]);
    ExpenseLine::factory()->create(['tenant_id' => $request->tenant_id, 'request_id' => $request->id, 'category_id' => $portal['hotel']->id, 'amount_cents' => 4_200_00, 'exceeds_policy' => true]);

    visitPage('expenses/portal-request', "{$portal['url']}/requests/{$request->id}", $dark, $mobile, $portal['enter'])
        ->assertSee('Anticipo de $4,200.00')
        ->assertSee('Visita a la planta de Monterrey · 9 al 11 nov 2026')
        // Where it goes: sent, with Beto now and the business days before it goes up, then the money.
        ->assertSeeIn('section[aria-label="En qué va"]', 'Enviada')
        ->assertSeeIn('section[aria-label="En qué va"] [aria-current=step]', 'Con Beto Ruiz')
        ->assertSeeIn('section[aria-label="En qué va"] [aria-current=step]', 'Si no contesta en 3 días hábiles, pasa a su jefe.')
        ->assertSeeIn('section[aria-label="En qué va"]', 'Entrega del dinero')
        ->assertSeeIn('section[aria-labelledby="expense-lines"] h2', 'Lo que estimó')
        ->assertSeeIn('section[aria-labelledby="expense-lines"]', 'Hospedaje')
        ->assertSeeIn('section[aria-labelledby="expense-lines"]', 'Excede la política')
        ->assertSee('Cancelar solicitud')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth', true)
        ->assertNoJavaScriptErrors()
        ->assertScript(cspViolations(), '[]');
})->with($looks);

it('shows the person what the SAT said of an invoice and what was read of it', function (bool $dark, bool $mobile): void {
    $portal = expensesPortal('Hospedaje');
    $request = ExpenseRequest::factory()->reimbursement()->status(RequestStatus::InReview)->create(['tenant_id' => $portal['ana']->tenant_id, 'employee_id' => $portal['ana']->id, 'amount_cents' => 8_000_00]);
    ExpenseLine::factory()->invoiced('5f8e2a1c-3b4d-4e6f-9a7b-1c2d3e4f5a6b')->create(['tenant_id' => $request->tenant_id, 'request_id' => $request->id, 'category_id' => $portal['hotel']->id, 'amount_cents' => 8_000_00, 'issuer_name' => 'HOTEL DE PRUEBA', 'sat_status' => SatStatus::Valid]);

    visitPage('expenses/portal-request', "{$portal['url']}/requests/{$request->id}", $dark, $mobile, $portal['enter'])
        ->assertSeeIn('section[aria-labelledby="expense-lines"]', 'Vigente en el SAT')
        ->assertSeeIn('section[aria-labelledby="expense-lines"]', 'HOTEL DE PRUEBA · RFC AAA010101AAA')
        ->assertSeeIn('section[aria-labelledby="expense-lines"]', '5F8E2A1C-3B4D-4E6F-9A7B-1C2D3E4F5A6B')
        ->assertSeeIn('section[aria-labelledby="expense-lines"]', "\$10,403.20\u{A0}MXN")
        ->assertNoJavaScriptErrors()
        ->assertScript(cspViolations(), '[]');
})->with($looks);

it('lets a person ask for an advance from the phone and see it with their manager', function (bool $dark): void {
    $portal = expensesPortal();

    visitPage('expenses/portal', $portal['url'], $dark, true, $portal['enter'])
        ->press('Pedir anticipo')
        ->assertButtonEnabled('Enviar solicitud')
        ->type('#expense-reason', 'Visita a la planta de Monterrey')
        // «Del» and «Al» picked on the design system's calendar, «Al» never before «Del», each a target of 48 px, in usted.
        ->click('#expense-starts-on')
        ->assertSee('Escriba la fecha o tóquela en el calendario.')
        ->assertDontSee('Escribe la fecha')
        ->click('[data-state="open"] [data-day="2026-11-09"] button')
        ->assertScript(calendarClosed(), true)
        ->click('#expense-ends-on')
        ->assertScript('() => document.querySelector(\'[data-day="2026-11-08"] button\')?.disabled ?? false', true)
        ->click('[data-state="open"] [data-day="2026-11-11"] button')
        ->assertScript(calendarClosed(), true)
        ->assertScript('() => document.querySelector(\'input[type=hidden][name="starts_on"]\').value', '2026-11-09')
        ->assertScript('() => document.querySelector(\'input[type=hidden][name="ends_on"]\').value', '2026-11-11')
        ->assertScript("() => [...document.querySelectorAll('[data-slot=date-picker] [data-slot=input-group]')].every((box) => box.getBoundingClientRect().height >= 48)", true)
        ->click('#expense-line-0-category')
        ->click('[role="option"]:has-text("Hospedaje")')
        ->assertScript(calendarClosed(), true)
        ->type('[id="expense-line-0-lines[0][amount]"]', '3000')
        ->press('Agregar concepto')
        ->assertScript(settled(), true)
        ->click('#expense-line-1-category')
        ->click('[role="option"]:has-text("Alimentos")')
        ->assertScript(calendarClosed(), true)
        ->type('[id="expense-line-1-lines[1][amount]"]', '1200.50')
        // The amounts with the decimal keyboard, and the total as it is written.
        ->assertAttribute('[id="expense-line-1-lines[1][amount]"]', 'inputmode', 'decimal')
        ->assertSeeIn('section[aria-labelledby="expense-lines-field"]', 'Cuánto estima')
        ->assertSeeIn('section[aria-labelledby="expense-lines-field"] li:last-child', '$4,200.50')
        ->press('Enviar solicitud')
        ->assertSee('Enviamos su solicitud. Le avisaremos cuando la respondan.')
        ->assertMissing('[role="dialog"]')
        ->assertSeeIn('section[aria-labelledby="expense-requests"]', 'Anticipo · Visita a la planta de Monterrey')
        ->assertSeeIn('section[aria-labelledby="expense-requests"]', '$4,200.50 MXN')
        ->assertSeeIn('section[aria-labelledby="expense-requests"]', 'Con su jefe')
        ->assertNoJavaScriptErrors()
        ->assertScript(cspViolations(), '[]');

    $request = ExpenseRequest::query()->sole();
    expect($request->only(['employee_id', 'amount_cents', 'approver_employee_id']))->toBe(['employee_id' => $portal['ana']->id, 'amount_cents' => 4_200_50, 'approver_employee_id' => $portal['boss']->id])
        ->and($request->status)->toBe(RequestStatus::AwaitingManager);
})->with(['light' => [false], 'dark' => [true]]);

// The receipt goes as the PDF of the bill: an upload reaches the browser tests' server with every byte above 0x7F turned
// into «?», so a JPEG never arrives whole there. The photo, its re-encoding and its camera data are proven in
// tests/Feature/Expenses (AttachReceiptTest, PortalTest).
it('lets a person keep what they spent with its receipt in «Por enviar» and ask for its reimbursement from the phone', function (bool $dark): void {
    Storage::fake(config()->string('filesystems.expense_files'));
    $portal = expensesPortal();

    visitPage('expenses/portal', $portal['url'], $dark, true, $portal['enter'])
        ->assertSee('Cada gasto se guarda al agregarlo, aquí y en la app. Pida el reembolso cuando quiera.')
        ->attach('#expense-file', __DIR__.'/../Fixtures/policy.pdf')
        ->assertSeeIn('[role=dialog]', 'Agregar gasto')
        ->assertSee('policy.pdf')
        ->click('#expense-line-0-category')
        ->click('[role="option"]:has-text("Hospedaje")')
        ->type('#expense-line-0-amount', '350')
        ->click('#expense-line-0-spent-on')
        ->click('[data-state="open"] [data-day="2026-11-02"] button')
        ->assertScript(calendarClosed(), true)
        ->type('#expense-line-0-description', 'Taxi del aeropuerto')
        ->press('Guardar gasto')
        ->assertSee('Guardamos su gasto en «Por enviar».')
        ->assertSeeIn('section[aria-labelledby="expense-pending"]', 'Por enviar · 1')
        ->assertSeeIn('section[aria-labelledby="expense-pending"]', 'Hospedaje')
        ->assertSeeIn('section[aria-labelledby="expense-pending"]', 'Taxi del aeropuerto')
        ->press('Pedir reembolso de $350.00')
        ->assertSeeIn('[role=dialog]', 'Gastos de este reembolso')
        ->assertChecked('#expense-send-'.ExpenseDraft::query()->sole()->id)
        ->type('#expense-send-reason', 'Taxi a la planta de Monterrey')
        ->click('[role=dialog] button[type=submit]')
        ->assertSee('Enviamos su solicitud de reembolso.')
        ->assertSeeIn('section[aria-labelledby="expense-lines"]', 'Taxi del aeropuerto')
        ->assertNoJavaScriptErrors()
        ->assertScript(cspViolations(), '[]');

    $line = ExpenseLine::query()->sole();
    expect(ExpenseRequest::query()->sole()->kind)->toBe(RequestKind::Reimbursement)
        ->and(ExpenseDraft::query()->count())->toBe(0)
        ->and($line->spent_on?->toDateString())->toBe('2026-11-02')
        ->and(Storage::disk(config()->string('filesystems.expense_files'))->exists($line->pdf_path ?? ''))->toBeTrue();
})->with(['light' => [false], 'dark' => [true]]);

// The XML of the invoice is plain ASCII, so it reaches the browser tests' server whole (unlike a JPEG, above).
it('keeps in «Por enviar» what was spent with the XML of its invoice, in the category the invoice says', function (bool $dark): void {
    Storage::fake(config()->string('filesystems.expense_files'));
    $portal = expensesPortal();
    tenantOf($portal['ana']->tenant_id)->forceFill(['rfc' => 'XAXX010101000'])->save();
    $portal['hotel']->forceFill(['sat_prefixes' => ['9011']])->save();

    visitPage('expenses/portal', $portal['url'], $dark, true, $portal['enter'])
        ->attach('#expense-file', __DIR__.'/../Fixtures/expenses/cfdi40-income.xml')
        ->assertSee('cfdi40-income.xml')
        ->type('#expense-line-0-amount', '3000')
        ->click('#expense-line-0-spent-on')
        ->click('[data-state="open"] [data-day="2026-11-02"] button')
        ->assertScript(calendarClosed(), true)
        ->press('Guardar gasto')
        ->assertSee('Guardamos su gasto en «Por enviar».')
        ->assertSeeIn('section[aria-labelledby="expense-pending"]', 'Hospedaje')
        ->click('section[aria-labelledby="expense-pending"] li button')
        ->assertSeeIn('[role=dialog]', 'Factura de')
        ->assertNoJavaScriptErrors()
        ->assertScript(cspViolations(), '[]');

    $kept = ExpenseDraft::query()->sole();
    expect($kept->category_id)->toBe($portal['hotel']->id)
        ->and(Storage::disk(config()->string('filesystems.expense_files'))->get($kept->xml_path ?? ''))->toBe(file_get_contents(__DIR__.'/../Fixtures/expenses/cfdi40-income.xml'));
})->with(['light' => [false], 'dark' => [true]]);

it('keeps an expense without its receipt, and leaves it out of the reimbursement until it has one', function (): void {
    $portal = expensesPortal();

    visitPage('expenses/portal', $portal['url'], reach: $portal['enter'])
        ->press('Agregar sin comprobante')
        ->assertSee('No entra en un reembolso hasta que le agregue la foto o la factura.')
        ->click('#expense-line-0-category')
        ->click('[role="option"]:has-text("Alimentos")')
        ->type('#expense-line-0-amount', '250')
        ->click('#expense-line-0-spent-on')
        ->click('[data-state="open"] [data-day="2026-11-02"] button')
        ->assertScript(calendarClosed(), true)
        ->press('Guardar sin comprobante')
        ->assertSee('Guardamos su gasto en «Por enviar».')
        ->assertSeeIn('section[aria-labelledby="expense-pending"]', 'Falta comprobante')
        // Nothing has its receipt yet: no «Pedir reembolso» at the foot.
        ->assertDontSee('Pedir reembolso')
        ->assertNoJavaScriptErrors();

    expect(ExpenseDraft::query()->sole()->photo_path)->toBeNull();
});

// P14: why an expense goes past the policy is asked once the proof is sent; moving it to the advance may say it, never must.
it('moves an expense past the policy to the advance without asking why, saying it is asked when the proof is sent', function (): void {
    $portal = expensesPortal();
    $tenantId = $portal['ana']->tenant_id;
    ExpensePolicy::factory()->create(['tenant_id' => $tenantId, 'no_invoice_cap_cents' => 300_00]);
    $advance = ExpenseRequest::factory()->status(RequestStatus::Released)->create(['tenant_id' => $tenantId, 'employee_id' => $portal['ana']->id, 'approver_employee_id' => $portal['boss']->id]);
    ExpenseDraft::factory()->ticket(str_repeat('a', 64))->create(['tenant_id' => $tenantId, 'employee_id' => $portal['ana']->id, 'category_id' => $portal['hotel']->id, 'amount_cents' => 350_00, 'spent_on' => '2026-11-01', 'exceeds_policy' => true]);

    visitPage('expenses/portal', $portal['url'], reach: $portal['enter'])
        ->click('section[aria-labelledby="expense-pending"] li button')
        ->press('Pasar al anticipo')
        ->assertSee('Si no lo dice ahora, se lo pediremos al enviar la comprobación.')
        ->assertScript("document.getElementById('expense-move-overrun').getAttribute('aria-required')", 'false')
        ->click('[role="dialog"] button[type="submit"]')
        ->assertSee('Pasamos el gasto a su anticipo.')
        ->assertNoJavaScriptErrors();

    expect(ExpenseLine::query()->sole()->only(['request_id', 'exceeds_policy', 'overrun_reason']))->toBe(['request_id' => $advance->id, 'exceeds_policy' => true, 'overrun_reason' => null]);
});

it('says in usted what is missing of an expense kept, without closing the sheet', function (): void {
    $portal = expensesPortal();

    visitPage('expenses/portal', $portal['url'], reach: $portal['enter'])
        ->press('Agregar sin comprobante')
        ->press('Guardar sin comprobante')
        ->assertSee('Escriba un monto mayor a cero, en pesos, como 1500.50.')
        ->assertPresent('[role="dialog"]');

    expect(ExpenseDraft::query()->count())->toBe(0);
});

/** Scrolls all that scrolls in the open sheet to its end, and says whether something did and its title and «Cerrar» are still in view. */
function sheetHeadStaysInView(): string
{
    return <<<'JS'
        () => {
            const sheet = document.querySelector('[role=dialog][data-slot=sheet-content]');
            const scrollers = [sheet, ...sheet.querySelectorAll('*')].filter((element) => ['auto', 'scroll'].includes(getComputedStyle(element).overflowY) && element.scrollHeight > element.clientHeight + 1);
            scrollers.forEach((element) => { element.scrollTop = element.scrollHeight; });
            const box = sheet.getBoundingClientRect();
            const shown = (element) => {
                const rect = element.getBoundingClientRect();
                const hit = document.elementFromPoint(rect.left + rect.width / 2, rect.top + rect.height / 2);

                return rect.top >= box.top - 1 && rect.bottom <= box.bottom + 1 && hit !== null && (hit === element || element.contains(hit) || hit.contains(element));
            };
            const close = [...sheet.querySelectorAll('button')].find((button) => button.textContent.trim() === 'Cerrar');

            return scrollers.some((element) => element.scrollTop > 0) && shown(sheet.querySelector('[data-slot=sheet-title]')) && close !== undefined && shown(close);
        }
        JS;
}

// A concept that is added comes into view above «Enviar solicitud», stuck to the foot of the phone, with the focus on its
// category: behind that foot its list of categories had no room to open (CI, PR #192).
it('brings each concept it adds into view above the foot of the sheet, its category in focus', function (bool $dark): void {
    $portal = expensesPortal();

    $page = visitPage('expenses/portal', $portal['url'], $dark, true, $portal['enter'])
        ->press('Pedir anticipo');

    foreach ([1, 2, 3] as $line) {
        $page->press('Agregar concepto')
            ->assertScript(eventually(<<<JS
                () => {
                    const category = document.getElementById('expense-line-{$line}-category');
                    const foot = [...document.querySelectorAll('[role="dialog"] button')].find((button) => button.textContent.includes('Enviar solicitud'))?.closest('.sticky');
                    return category !== null && foot != null && document.activeElement === category
                        && category.getBoundingClientRect().top >= 0 && category.getBoundingClientRect().bottom <= foot.getBoundingClientRect().top;
                }
                JS), true);
    }
})->with(['light' => [false], 'dark' => [true]]);

it('keeps the title and «Cerrar» of «Pedir anticipo» on top while its form scrolls, as an app sheet', function (bool $dark): void {
    $portal = expensesPortal();

    visitPage('expenses/portal', $portal['url'], $dark, true, $portal['enter'])
        ->press('Pedir anticipo')
        ->press('Agregar concepto')
        ->press('Agregar concepto')
        ->assertScript(sheetHeadStaysInView(), true)
        ->assertNoJavaScriptErrors();
})->with(['light' => [false], 'dark' => [true]]);

it('says in usted what is missing, without closing the form', function (): void {
    $portal = expensesPortal();

    visitPage('expenses/portal', $portal['url'], reach: $portal['enter'])
        ->press('Pedir anticipo')
        ->press('Enviar solicitud')
        ->assertSee('Escriba un monto mayor a cero, en pesos, como 1500.50.')
        ->assertSee('Elija la categoría de este concepto.')
        ->assertPresent('[role="dialog"]');

    expect(ExpenseRequest::query()->count())->toBe(0);
});

/** Ana's advance of $4,200, its money given on Thursday 5 November, with its hotel estimated. */
function releasedAdvance(array $portal): ExpenseRequest
{
    $advance = ExpenseRequest::factory()->status(RequestStatus::Released)->create(['tenant_id' => $portal['ana']->tenant_id, 'employee_id' => $portal['ana']->id]);
    ExpenseLine::factory()->create(['tenant_id' => $advance->tenant_id, 'request_id' => $advance->id, 'category_id' => $portal['hotel']->id, 'amount_cents' => 4_200_00]);

    return $advance;
}

it('lets a person prove their advance from the phone, the camera first, and send it to accounting', function (bool $dark): void {
    Storage::fake(config()->string('filesystems.expense_files'));
    $portal = expensesPortal('Atrás');
    $advance = releasedAdvance($portal);

    // The photo goes as the PDF of the bill: see above why a JPEG never reaches the browser tests' server whole.
    visitPage('expenses/portal-request', "{$portal['url']}/requests/{$advance->id}", $dark, true, $portal['enter'])
        ->assertSee('Compruebe su anticipo')
        ->assertSee('Aún no agrega gastos.')
        ->assertAttribute('#expense-photo', 'capture', 'environment')
        ->assertAttribute('#expense-photo', 'accept', 'image/*')
        ->attach('#expense-photo', __DIR__.'/../Fixtures/policy.pdf')
        ->assertSeeIn('[role=dialog]', 'Listo: policy.pdf')
        // «Tomar foto» hands the photo over and forgets it, so the same one can be taken again.
        ->assertScript("() => document.querySelector('#expense-photo').value", '')
        ->assertAttribute('[id="expense-line-0-lines[0][amount]"]', 'inputmode', 'decimal')
        // The day on the design system's calendar, never after today, a target of 48 px.
        ->assertScript("() => document.querySelector('[data-slot=date-picker]:has(#expense-line-0-spent-on) [data-slot=input-group]').getBoundingClientRect().height >= 48", true)
        ->click('#expense-line-0-category')
        ->click('[role="option"]:has-text("Hospedaje")')
        ->assertScript(calendarClosed(), true)
        ->type('[id="expense-line-0-lines[0][amount]"]', '3900')
        ->click('#expense-line-0-spent-on')
        ->assertScript(eventually('() => document.querySelector(\'[data-day="2026-11-03"] button\').disabled === true'), true)
        ->click('[data-state="open"] [data-day="2026-11-02"] button')
        ->assertScript(calendarClosed(), true)
        ->click('[role=dialog] button[type=submit]')
        ->assertSee('Agregamos el gasto. Envíe la comprobación cuando tenga todos.')
        ->assertSeeIn('section[aria-labelledby="expense-proof"]', '$3,900.00 MXN')
        ->assertSeeIn('section[aria-labelledby="expense-proof"]', 'Gastos del anticipo · 1')
        ->assertSee('Comprobado')
        ->assertSee('Le quedan por comprobar')
        // The sheet that added it slides out while the page takes clicks again: the next one waits for it to be gone.
        ->assertScript(noDialogLeft(), true)
        // A row opens all of the expense, with its receipt to download.
        ->click('section[aria-labelledby="expense-proof"] li button')
        ->assertScript(eventually("() => /^\\/me\\/acme\\/expenses\\/requests\\/{$advance->id}\\/lines\\/[0-9a-f-]{36}\\/file\\?kind=pdf$/.test(document.querySelector('[role=dialog][data-state=open] a[aria-label=\"Descargar PDF\"]').getAttribute('href'))"), true)
        ->assertSeeIn('[role=dialog]', 'Quitar este gasto')
        ->press('Cerrar')
        ->assertScript(noDialogLeft(), true)
        ->press('Enviar comprobación')
        ->click('[role=alertdialog] button[type=submit], [role=dialog] button[type=submit]')
        ->assertSee('Enviamos su comprobación. Contabilidad revisará cada comprobante.')
        ->assertSee('En revisión')
        ->assertDontSee('Agregar gasto')
        ->assertNoJavaScriptErrors()
        ->assertScript(cspViolations(), '[]');

    $line = ExpenseLine::query()->where('phase', 'actual')->sole();
    expect($advance->refresh()->status)->toBe(RequestStatus::InReview)
        ->and([$line->amount_cents, $line->spent_on?->toDateString()])->toBe([3_900_00, '2026-11-02'])
        ->and(Storage::disk(config()->string('filesystems.expense_files'))->exists($line->pdf_path ?? ''))->toBeTrue();
})->with(['light' => [false], 'dark' => [true]]);

it('lets a person add to their advance an expense without its receipt, and keeps «Enviar comprobación» off until it has one', function (): void {
    $portal = expensesPortal('Atrás');
    $advance = releasedAdvance($portal);

    visitPage('expenses/portal-request', "{$portal['url']}/requests/{$advance->id}", reach: $portal['enter'])
        ->press('Agregar sin comprobante')
        ->click('#expense-line-0-category')
        ->click('[role="option"]:has-text("Hospedaje")')
        ->type('[id="expense-line-0-lines[0][amount]"]', '250')
        ->click('#expense-line-0-spent-on')
        ->click('[data-state="open"] [data-day="2026-11-02"] button')
        ->assertScript(calendarClosed(), true)
        ->click('[role=dialog] button[type=submit]')
        ->assertSeeIn('section[aria-labelledby="expense-proof"]', 'Falta comprobante')
        ->assertSee('Falta el comprobante de Hospedaje.')
        ->assertButtonDisabled('Enviar comprobación')
        ->assertScript(noDialogLeft(), true)
        ->click('section[aria-labelledby="expense-proof"] li button')
        ->assertSeeIn('[role=dialog]', 'Tomar foto del comprobante')
        ->assertNoJavaScriptErrors();

    expect(ExpenseLine::query()->where('phase', 'actual')->sole()->pdf_path)->toBeNull();
});

// noDialogLeft() is what the tests wait on before opening the next sheet: the sheet that closes stays in the page while it
// slides out, and a selector run then reads it instead of the next one (two submit buttons, a link that is null).
it('waits for the sheet that closes to be gone, not only closed, in noDialogLeft()', function (): void {
    $portal = expensesPortal('Atrás');
    $advance = releasedAdvance($portal);

    $page = visitPage('expenses/portal-request', "{$portal['url']}/requests/{$advance->id}", reach: $portal['enter'])
        ->press('Agregar sin comprobante')
        ->click('#expense-line-0-category')
        ->click('[role="option"]:has-text("Hospedaje")')
        ->type('[id="expense-line-0-lines[0][amount]"]', '250')
        ->click('#expense-line-0-spent-on')
        ->click('[data-state="open"] [data-day="2026-11-02"] button')
        ->assertScript(calendarClosed(), true)
        // A slow runner, made certain: the sheet takes 1.5 s to slide out.
        ->assertScript('() => { const slow = new CSSStyleSheet(); slow.replaceSync("[data-slot=sheet-content][data-state=closed] { animation-duration: 1500ms !important; }"); document.adoptedStyleSheets = [...document.adoptedStyleSheets, slow]; return true; }', true)
        ->click('[role=dialog] button[type=submit]')
        // The race the tests had: the sheet is closed and still in the page.
        ->assertScript(eventually('() => document.querySelector(\'[role=dialog][data-state=closed]\') !== null'), true);

    // `script()` answers once: where noDialogLeft() answers, no dialog may be left in the page.
    expect($page->script('() => ('.noDialogLeft().')().then((none) => none && document.querySelector("[role=dialog]") === null)'))->toBeTrue();
});

it('takes the XML of an invoice from «Subir factura» and says what the policy takes without invoice', function (): void {
    Storage::fake(config()->string('filesystems.expense_files'));
    $portal = expensesPortal('Atrás');
    tenantOf($portal['ana']->tenant_id)->forceFill(['rfc' => 'XAXX010101000'])->save();
    ExpensePolicy::factory()->create(['tenant_id' => $portal['ana']->tenant_id, 'no_invoice_cap_cents' => 1_500_00, 'no_invoice_request_cap_cents' => 2_000_00]);
    $portal['hotel']->forceFill(['sat_prefixes' => ['9011']])->save();
    $advance = releasedAdvance($portal);
    // What the advance already has without invoice counts against its cap per request (C-17).
    ExpenseLine::factory()->actual()->create(['tenant_id' => $advance->tenant_id, 'request_id' => $advance->id, 'category_id' => $portal['hotel']->id, 'amount_cents' => 640_00, 'photo_path' => 'receipts/taxi.jpg']);

    visitPage('expenses/portal-request', "{$portal['url']}/requests/{$advance->id}", reach: $portal['enter'])
        ->attach('#expense-file', __DIR__.'/../Fixtures/expenses/cfdi40-income.xml')
        ->assertSeeIn('[role=dialog]', 'Listo: cfdi40-income.xml')
        ->assertDontSeeIn('[role=dialog]', 'Su empresa acepta hasta')
        ->click('[role=dialog] label:has-text("Sin factura")')
        ->assertSeeIn('[role=dialog]', 'Su empresa acepta hasta $1,500.00 por gasto sin factura y $2,000.00 por solicitud; le quedan $1,360.00. Si pasa de ahí, se marca como fuera de su política.')
        ->click('[role=dialog] label:has-text("Con factura")')
        ->type('[id="expense-line-0-lines[0][amount]"]', '3000')
        ->type('#expense-line-0-spent-on', '02112026')
        ->assertScript('() => document.querySelector(\'input[type=hidden][name="lines[0][spent_on]"]\').value', '2026-11-02')
        ->click('[role=dialog] button[type=submit]')
        ->assertSee('Agregamos el gasto. Envíe la comprobación cuando tenga todos.')
        ->assertNoJavaScriptErrors();

    expect(ExpenseLine::query()->where('phase', 'actual')->whereNotNull('xml_path')->sole()->deductible)->toBeTrue();
});

// C-27: the person says how they paid what they spent; what the company wallet paid is never held to the caps without
// invoice, and what the company paid is never proven of the advance.
it('lets a person say the company wallet paid an expense, never asks why past the caps without invoice, and sets it apart of the advance', function (bool $dark): void {
    Storage::fake(config()->string('filesystems.expense_files'));
    $portal = expensesPortal('Atrás');
    ExpensePolicy::factory()->create(['tenant_id' => $portal['ana']->tenant_id, 'no_invoice_cap_cents' => 500_00]);
    $advance = releasedAdvance($portal);
    $advance->forceFill(['released_cents' => 4_200_00])->save();

    visitPage('expenses/portal-request', "{$portal['url']}/requests/{$advance->id}", $dark, true, $portal['enter'])
        ->attach('#expense-photo', __DIR__.'/../Fixtures/policy.pdf')
        ->assertScript('() => document.querySelector(\'[role=dialog] fieldset:has(input[name="lines[0][paid_with]"]) legend\').textContent', '¿Cómo lo pagó?')
        ->assertScript('() => document.querySelector(\'[role=dialog] input[name="lines[0][paid_with]"]:checked\').value', 'own')
        ->assertSeeIn('[role=dialog]', 'Su empresa acepta hasta $500.00 por gasto sin factura')
        ->click('[role=dialog] label:has-text("Monedero")')
        ->assertDontSeeIn('[role=dialog]', 'Su empresa acepta hasta')
        // Three choices side by side, each a target of 48 px, inside the sheet of a phone.
        ->assertScript('() => [...document.querySelectorAll(\'[role=dialog] fieldset:has(input[name="lines[0][paid_with]"]) label\')].every((choice) => choice.getBoundingClientRect().height >= 48 && choice.getBoundingClientRect().right <= document.querySelector("[role=dialog]").getBoundingClientRect().right)', true)
        // Short names, each on one line of a 48 px target, and a line under them that says what the chosen one means.
        ->assertScript('() => [...document.querySelectorAll(\'[role=dialog] fieldset:has(input[name="lines[0][paid_with]"]) label\')].every((choice) => choice.getBoundingClientRect().height <= 56)', true)
        ->assertSeeIn('[role=dialog]', 'Monedero de la empresa: basta con la foto del ticket.')
        ->click('[role=dialog] label:has-text("Tarjeta")')
        ->assertSeeIn('[role=dialog]', 'Tarjeta de la empresa: suba la factura a nombre de la empresa.')
        ->click('[role=dialog] label:has-text("Monedero")')
        ->click('#expense-line-0-category')
        ->click('[role="option"]:has-text("Hospedaje")')
        ->assertScript(calendarClosed(), true)
        ->type('[id="expense-line-0-lines[0][amount]"]', '900')
        ->type('#expense-line-0-description', 'Gasolina')
        ->assertDontSee('¿Por qué se pasó de su política?')
        ->click('#expense-line-0-spent-on')
        ->click('[data-state="open"] [data-day="2026-11-02"] button')
        ->assertScript(calendarClosed(), true)
        ->click('[role=dialog] button[type=submit]')
        ->assertSee('Agregamos el gasto. Envíe la comprobación cuando tenga todos.')
        // What the company paid goes on a line of its own, read whole on a phone: nothing in the row is cut off.
        ->assertSeeIn('section[aria-labelledby="expense-proof"]', '2 nov 2026 · Gasolina')
        ->assertSeeIn('section[aria-labelledby="expense-proof"]', 'Pagado con: Monedero de la empresa')
        ->assertScript('() => [...document.querySelectorAll(\'section[aria-labelledby="expense-proof"] li .text-meta\')].every((line) => line.scrollWidth <= line.clientWidth)', true)
        ->assertSee('Pagó la empresa')
        ->assertSee('$900.00')
        ->assertSee('Le quedan por comprobar')
        ->assertNoJavaScriptErrors()
        ->assertScript(cspViolations(), '[]');

    expect(ExpenseLine::query()->where('phase', 'actual')->sole()->only(['paid_with', 'exceeds_policy']))->toBe(['paid_with' => PaidWith::CompanyWallet, 'exceeds_policy' => false]);
})->with(['light' => [false], 'dark' => [true]]);

// C-17: past the policy, the person says why, asked as soon as the amount goes past the cap and never optional.
it('adds an expense that goes past the policy without asking why, and asks it when the proof is sent', function (bool $dark): void {
    Storage::fake(config()->string('filesystems.expense_files'));
    $portal = expensesPortal('Atrás');
    $policy = ExpensePolicy::factory()->create(['tenant_id' => $portal['ana']->tenant_id]);
    ExpensePolicyCap::factory()->create(['tenant_id' => $policy->tenant_id, 'policy_id' => $policy->id, 'category_id' => $portal['hotel']->id, 'max_cents' => 3_000_00]);
    $advance = releasedAdvance($portal);

    visitPage('expenses/portal-request', "{$portal['url']}/requests/{$advance->id}", $dark, true, $portal['enter'])
        ->attach('#expense-photo', __DIR__.'/../Fixtures/policy.pdf')
        ->click('#expense-line-0-category')
        ->click('[role="option"]:has-text("Hospedaje")')
        ->assertScript(calendarClosed(), true)
        ->type('[id="expense-line-0-lines[0][amount]"]', '3000')
        ->assertDontSee('¿Por qué se pasó de su política?')
        ->type('[id="expense-line-0-lines[0][amount]"]', '3900')
        ->assertSeeIn('[role=dialog]', '¿Por qué se pasó de su política?')
        ->click('#expense-line-0-spent-on')
        ->click('[data-state="open"] [data-day="2026-11-02"] button')
        ->assertScript(calendarClosed(), true)
        // Without saying why: the server adds it anyway, and never asks it here.
        ->click('[role=dialog] button[type=submit]')
        ->assertSee('Agregamos el gasto. Envíe la comprobación cuando tenga todos.')
        ->assertDontSee('Cuéntenos por qué se pasó')
        ->assertScript(noDialogLeft(), true)
        // It is asked when the proof is sent, in a sheet of its own, for each expense that goes past.
        ->press('Enviar comprobación')
        ->assertSeeIn('[role=dialog]', 'Antes de enviarla, diga por qué estos gastos pasan su política.')
        ->type('[role=dialog] textarea[name^="overrun_reasons"]', 'Solo quedaba la suite del hotel.')
        ->click('[role=dialog] button[type=submit]')
        ->assertSee('Enviamos su comprobación. Contabilidad revisará cada comprobante.')
        ->assertNoJavaScriptErrors()
        ->assertScript(cspViolations(), '[]');

    expect(ExpenseLine::query()->where('phase', 'actual')->sole()->only(['exceeds_policy', 'overrun_reason']))->toBe(['exceeds_policy' => true, 'overrun_reason' => 'Solo quedaba la suite del hotel.'])
        ->and($advance->refresh()->status)->toBe(RequestStatus::InReview);
})->with(['light' => [false], 'dark' => [true]]);

it('asks why a line of a new request goes past the policy, before sending it', function (): void {
    $portal = expensesPortal();
    $policy = ExpensePolicy::factory()->create(['tenant_id' => $portal['ana']->tenant_id]);
    ExpensePolicyCap::factory()->create(['tenant_id' => $policy->tenant_id, 'policy_id' => $policy->id, 'category_id' => $portal['hotel']->id, 'max_cents' => 2_500_00]);

    visitPage('expenses/portal', $portal['url'], false, true, $portal['enter'])
        ->press('Pedir anticipo')
        ->type('#expense-reason', 'Visita a la planta de Monterrey')
        ->click('#expense-starts-on')
        ->click('[data-state="open"] [data-day="2026-11-09"] button')
        ->assertScript(calendarClosed(), true)
        ->click('#expense-ends-on')
        ->click('[data-state="open"] [data-day="2026-11-11"] button')
        ->assertScript(calendarClosed(), true)
        ->click('#expense-line-0-category')
        ->click('[role="option"]:has-text("Hospedaje")')
        ->assertScript(calendarClosed(), true)
        ->type('[id="expense-line-0-lines[0][amount]"]', '3000')
        ->assertSee('¿Por qué se pasó de su política?')
        // Sent empty, the server says what is missing, in its words.
        ->press('Enviar solicitud')
        ->assertSee('Este gasto pasa de lo que permite su política. Cuéntenos por qué se pasó.')
        ->type('#expense-line-0-overrun', 'Es temporada alta en Monterrey.')
        ->press('Enviar solicitud')
        ->assertSee('Enviamos su solicitud. Le avisaremos cuando la respondan.')
        ->assertNoJavaScriptErrors();

    expect(ExpenseLine::query()->sole()->only(['exceeds_policy', 'overrun_reason']))->toBe(['exceeds_policy' => true, 'overrun_reason' => 'Es temporada alta en Monterrey.']);
});

it('tells the person what was given of their advance and the day to prove it, and what to do once that day went by', function (bool $overdue, bool $dark): void {
    $portal = expensesPortal('Atrás');
    $advance = releasedAdvance($portal);
    $advance->forceFill(['released_cents' => 3_000_00, 'overdue_at' => $overdue ? now() : null])->save();

    $page = visitPage('expenses/portal-request', "{$portal['url']}/requests/{$advance->id}", $dark, true, $portal['enter'])
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth', true)
        ->assertNoJavaScriptErrors()
        ->assertScript(cspViolations(), '[]');

    $overdue
        ? $page->assertSee('Su plazo venció')->assertSee('Venció el 25 nov 2026')->assertSee('¿Qué hago?')->assertSee('hable con contabilidad para devolver lo que no comprobó')
            ->assertSee('Falta comprobar')->assertSee('$3,000.00')->assertDontSee('Compruebe su anticipo')
        : $page->assertSee('Compruebe su anticipo')->assertSee('Se le entregaron $3,000.00 · a más tardar el 25 nov 2026')->assertSee('Entregado')->assertDontSee('Su plazo venció');
})->with(['given' => [false], 'overdue' => [true]])->with(['light' => [false], 'dark' => [true]]);

it('lets a person say they spent nothing of their advance, after confirming it', function (): void {
    $portal = expensesPortal('Atrás');
    $advance = releasedAdvance($portal);

    visitPage('expenses/portal-request', "{$portal['url']}/requests/{$advance->id}", reach: $portal['enter'])
        ->press('No gasté nada')
        ->assertSee('¿No gastó nada de su anticipo?')
        ->click('[role=alertdialog] button[type=submit], [role=dialog] button[type=submit]')
        ->assertSee('Registramos que no gastó su anticipo. Contabilidad confirmará cuando lo devuelva.')
        ->assertSee('Le sobraron $4,200.00')
        ->assertSee('Por devolver')
        ->assertDontSee('No gasté nada')
        ->assertNoJavaScriptErrors()
        ->assertScript(cspViolations(), '[]');

    expect($advance->refresh()->status)->toBe(RequestStatus::Approved);
});

it('tells the person what to fix, in accounting\'s words, and lets them take another photo at once', function (bool $dark, bool $mobile): void {
    Storage::fake(config()->string('filesystems.expense_files'));
    $portal = expensesPortal('Hospedaje');
    $request = ExpenseRequest::factory()->reimbursement()->status(RequestStatus::InReview)->create(['tenant_id' => $portal['ana']->tenant_id, 'employee_id' => $portal['ana']->id, 'amount_cents' => 3_400_00]);
    $line = ExpenseLine::factory()->actual()->create(['tenant_id' => $request->tenant_id, 'request_id' => $request->id, 'category_id' => $portal['hotel']->id, 'amount_cents' => 3_000_00, 'description' => 'Cena con cliente', 'photo_path' => 'receipts/old.jpg', 'status' => 'rejected', 'rejection_reason' => 'La foto no se lee.']);
    ExpenseLine::factory()->actual()->create(['tenant_id' => $request->tenant_id, 'request_id' => $request->id, 'category_id' => $portal['hotel']->id, 'amount_cents' => 400_00, 'photo_path' => 'receipts/taxi.jpg', 'status' => 'accepted']);
    // One accounting still reviews: it is neither to fix nor accepted.
    ExpenseLine::factory()->actual()->create(['tenant_id' => $request->tenant_id, 'request_id' => $request->id, 'category_id' => $portal['hotel']->id, 'amount_cents' => 250_00, 'photo_path' => 'receipts/bus.jpg']);

    visitPage('expenses/portal-request', "{$portal['url']}/requests/{$request->id}", $dark, $mobile, $portal['enter'])
        ->assertSee('Corrija 1 comprobante')
        ->assertSeeIn('ul[aria-label="Comprobantes rechazados"]', 'Hospedaje · Cena con cliente')
        ->assertSeeIn('ul[aria-label="Comprobantes rechazados"]', 'Rechazado')
        ->assertSeeIn('ul[aria-label="Comprobantes rechazados"]', 'Contabilidad dice:')
        ->assertSeeIn('ul[aria-label="Comprobantes rechazados"]', '«La foto no se lee.»')
        ->assertSeeIn('section[aria-labelledby="expense-reviewing"]', 'En revisión · 1')
        ->assertSee('Ya aceptados · 1')
        ->assertSee('Cancelar solicitud')
        ->assertAttribute("#expense-retake-{$line->id}", 'capture', 'environment')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth', true)
        ->attach("#expense-retake-{$line->id}", __DIR__.'/../Fixtures/policy.pdf')
        ->assertSeeIn('[role=dialog]', 'Reemplazar comprobante de Hospedaje')
        ->assertSeeIn('[role=dialog]', 'Listo: policy.pdf')
        ->click('[role=dialog] button[type=submit]')
        ->assertSee('Reemplazamos el comprobante. Contabilidad lo revisará de nuevo.')
        ->assertDontSee('La foto no se lee.')
        ->assertNoJavaScriptErrors()
        ->assertScript(cspViolations(), '[]');

    expect($line->refresh()->status->value)->toBe('pending');
})->with($looks);

it('lets the person cancel a request with a rejected receipt', function (): void {
    $portal = expensesPortal('Hospedaje');
    $request = ExpenseRequest::factory()->reimbursement()->status(RequestStatus::InReview)->create(['tenant_id' => $portal['ana']->tenant_id, 'employee_id' => $portal['ana']->id]);
    ExpenseLine::factory()->actual()->create(['tenant_id' => $request->tenant_id, 'request_id' => $request->id, 'category_id' => $portal['hotel']->id, 'status' => 'rejected', 'rejection_reason' => 'No es de la empresa.']);

    visitPage('expenses/portal-request', "{$portal['url']}/requests/{$request->id}", reach: $portal['enter'])
        ->press('Cancelar solicitud')
        ->assertSee('¿Cancelar su solicitud?')
        ->click('[role=alertdialog] button[type=submit], [role=dialog] button[type=submit]')
        ->assertSee('Cancelamos su solicitud.')
        ->assertSee('Cancelada')
        ->assertDontSee('Cancelar solicitud')
        ->assertNoJavaScriptErrors();

    expect($request->refresh()->status)->toBe(RequestStatus::Cancelled);
});

it('tells the person how much of their advance they owe', function (bool $dark, bool $mobile): void {
    $portal = expensesPortal('Atrás');
    $advance = releasedAdvance($portal);
    $advance->forceFill(['status' => RequestStatus::Approved])->save();
    ExpenseLine::factory()->actual()->create(['tenant_id' => $advance->tenant_id, 'request_id' => $advance->id, 'category_id' => $portal['hotel']->id, 'amount_cents' => 3_400_00, 'status' => 'accepted', 'photo_path' => 'receipts/hotel.jpg']);

    visitPage('expenses/portal-request', "{$portal['url']}/requests/{$advance->id}", $dark, $mobile, $portal['enter'])
        ->assertSee('Le sobraron $800.00')
        ->assertSee('Por devolver')
        ->assertSee('$800.00 MXN')
        ->assertSee('Entrégueselos a contabilidad.')
        ->assertDontSee('Cancelar solicitud')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth', true)
        ->assertNoJavaScriptErrors()
        ->assertScript(cspViolations(), '[]');
})->with($looks);
