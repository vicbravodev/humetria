<?php

declare(strict_types=1);

use App\Modules\Expenses\Enums\RequestStatus;
use App\Modules\Expenses\Enums\SatStatus;
use App\Modules\Expenses\Models\ExpenseApproval;
use App\Modules\Expenses\Models\ExpenseCategory;
use App\Modules\Expenses\Models\ExpenseLine;
use App\Modules\Expenses\Models\ExpenseRequest;
use App\Modules\Organization\Models\Employee;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Support\Facades\Queue;

// Light and dark, on a desktop and on a phone.
$looks = [
    'light' => [false, false],
    'dark' => [true, false],
    'light, phone' => [false, true],
    'dark, phone' => [true, true],
];

/**
 * The owner of Acme in the panel, on Thursday 5 November 2026, with Ana's advance approved by Beto and waiting to be released,
 * its hotel above the policy and an invoice the SAT does not know.
 *
 * @return array{url: string, request: ExpenseRequest, line: ExpenseLine}
 */
function expenseRequestsPanel(): array
{
    test()->travelTo('2026-11-05 18:00:00');
    Queue::fake();
    $url = signInToPanel();
    $tenant = Tenant::query()->where('slug', 'acme')->sole();
    workIn($tenant);
    $boss = Employee::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Beto Ruiz']);
    $ana = Employee::factory()->reportingTo($boss)->create(['name' => 'Ana Solís']);
    $hotel = ExpenseCategory::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Hospedaje']);
    $request = ExpenseRequest::factory()->status(RequestStatus::AwaitingAccounting)->create(['tenant_id' => $tenant->id, 'employee_id' => $ana->id, 'amount_cents' => 4_200_00, 'created_at' => '2026-11-02 18:00:00']);
    ExpenseApproval::factory()->create(['tenant_id' => $tenant->id, 'request_id' => $request->id, 'approver_employee_id' => $boss->id]);
    $line = ExpenseLine::factory()->invoiced('6f0c6a40-1b7e-4b47-9a52-3d1e2f9a8c11')->create(['tenant_id' => $tenant->id, 'request_id' => $request->id, 'category_id' => $hotel->id, 'amount_cents' => 4_200_00, 'exceeds_policy' => true, 'sat_status' => SatStatus::NotFound]);

    return ['url' => "{$url}/expenses/requests", 'request' => $request, 'line' => $line];
}

it('lists what waits to be released, with how many each tab holds', function (bool $dark, bool $mobile): void {
    $panel = expenseRequestsPanel();

    visitPage('expenses/requests', $panel['url'], $dark, $mobile)
        ->assertSee('Solicitudes')
        ->assertSee('1 por liberar')
        ->assertSeeIn('nav[aria-label="Estado de las solicitudes"]', 'Por liberar')
        ->assertSeeIn('nav[aria-label="Estado de las solicitudes"]', 'Vencidos')
        ->assertSee('Ana Solís')
        ->assertSee('Anticipo')
        ->assertSee('$4,200.00')
        // The header says the currency; on a phone the table turns into cards without it, so the amount says it itself.
        ->assertScript('() => document.querySelector("thead").textContent.includes("Monto (MXN)")', true)
        ->assertScript('() => document.querySelector("tbody").innerText.includes("$4,200.00\u00a0MXN")', $mobile)
        ->assertNoJavaScriptErrors()
        ->assertScript(cspViolations(), '[]');
})->with($looks);

it('writes the days and the amount of a request short, each on one line, so the row of the list stays low', function (): void {
    $panel = expenseRequestsPanel();

    resizeTo(visit($panel['url'])->assertSee('Ana Solís'), 1350, 900)
        ->assertScript('() => { const lines = (cell) => { const range = document.createRange(); range.selectNodeContents(cell); return new Set([...range.getClientRects()].map((rect) => Math.round(rect.top))).size; }; const days = document.querySelector("tbody tr td:nth-child(3)"); const amount = document.querySelector("tbody tr td:last-child"); return lines(days) === 1 && !/ de /.test(days.textContent) && lines(amount) === 1; }', true);
});

it('reads the amount of each request to the right, 24 px from the edge, in the last column', function (): void {
    $panel = expenseRequestsPanel();

    resizeTo(visit($panel['url'])->assertSee('Ana Solís'), 1350)
        ->assertScript(amountColumnAligned(), true)
        ->assertScript('() => [...document.querySelectorAll("thead th")].at(-1).textContent', 'Monto (MXN)');
});

it('tells an empty tab that nothing waits', function (): void {
    $panel = expenseRequestsPanel();

    visitPage('expenses/requests', "{$panel['url']}?tab=overdue")
        ->assertSee('No hay anticipos vencidos.')
        ->assertNoJavaScriptErrors();
});

it('opens a request with its approvals, its lines and what the SAT said', function (bool $dark, bool $mobile): void {
    $panel = expenseRequestsPanel();
    ExpenseLine::factory()->create(['tenant_id' => $panel['line']->tenant_id, 'request_id' => $panel['request']->id, 'category_id' => $panel['line']->category_id, 'amount_cents' => 4_200_00]);

    visitPage('expenses/request', "{$panel['url']}/{$panel['request']->id}", $dark, $mobile)
        ->assertSee("Anticipo de \$4,200.00\u{A0}MXN")
        ->assertSee('Con contabilidad')
        ->assertSeeIn('section[aria-labelledby="expense-approvals"]', 'Nivel 1 · Beto Ruiz')
        ->assertSeeIn('#expense-estimates', 'Conceptos estimados')
        ->assertSeeIn('section[aria-labelledby="expense-lines"]', 'Excede la política')
        ->assertSeeIn('section[aria-labelledby="expense-lines"]', 'No está en el SAT')
        ->assertSeeIn('section[aria-labelledby="expense-lines"]', "De una factura por \$10,403.20\u{A0}MXN")
        ->assertAttribute('section[aria-labelledby="expense-lines"] a[aria-label="Descargar Factura (XML)"]', 'href', "/admin/acme/expenses/requests/{$panel['request']->id}/lines/{$panel['line']->id}/xml")
        ->assertSee('Liberar anticipo')
        ->assertNoJavaScriptErrors()
        ->assertScript(cspViolations(), '[]');
})->with($looks);

it('lets the owner release an advance in place of accounting', function (): void {
    $panel = expenseRequestsPanel();

    visitPage('expenses/request', "{$panel['url']}/{$panel['request']->id}")
        ->click('Liberar anticipo')
        ->assertSee('Liberar el anticipo de Ana Solís')
        ->assertValue('[role=dialog] input[name=amount]', '4200.00')
        ->clear('[role=dialog] input[name=amount]')
        ->type('[role=dialog] input[name=amount]', '3000')
        ->click('[role=dialog] button[type=submit]')
        ->assertSee('Anticipo liberado.')
        ->assertSee('Entregado')
        ->assertSee('Comprobar a más tardar')
        ->assertDontSee('Liberar anticipo')
        ->assertNoJavaScriptErrors();

    expect($panel['request']->refresh()->only(['status', 'released_cents']))->toBe(['status' => RequestStatus::Released, 'released_cents' => 3_000_00]);
});

it('lets the owner reject an advance with its reason', function (): void {
    $panel = expenseRequestsPanel();

    visitPage('expenses/request', "{$panel['url']}/{$panel['request']->id}")
        ->click('main button:has-text("Rechazar")')
        ->assertSee('Ana Solís leerá el motivo que escribas.')
        ->type('[role=dialog] textarea', 'Sin presupuesto este mes.')
        ->click('[role=dialog] button[type=submit]')
        ->assertSee('Solicitud rechazada.')
        ->assertSee('Motivo: Sin presupuesto este mes.')
        ->assertNoJavaScriptErrors();

    expect($panel['request']->refresh()->status)->toBe(RequestStatus::Rejected);
});

/**
 * Ana's reimbursement in review in the panel: a hotel of $3,000 and a taxi of $350, each with its photo.
 *
 * @return array{url: string, request: ExpenseRequest, line: ExpenseLine}
 */
function expenseReviewPanel(): array
{
    $panel = expenseRequestsPanel();
    $request = $panel['request'];
    $request->forceFill(['kind' => 'reimbursement', 'status' => RequestStatus::InReview, 'amount_cents' => 3_350_00])->save();
    ExpenseLine::query()->where('request_id', $request->id)->delete();
    $hotel = ExpenseCategory::query()->where('name', 'Hospedaje')->sole();
    $taxi = ExpenseCategory::factory()->create(['tenant_id' => $request->tenant_id, 'name' => 'Transporte']);

    foreach ([[$hotel, 3_000_00], [$taxi, 350_00]] as [$category, $cents]) {
        ExpenseLine::factory()->actual()->create(['tenant_id' => $request->tenant_id, 'request_id' => $request->id, 'category_id' => $category->id, 'amount_cents' => $cents, 'photo_path' => 'receipts/foto.jpg']);
    }

    return $panel;
}

it('reviews each receipt: rejects the hotel with its reason and accepts the taxi', function (bool $dark, bool $mobile): void {
    $panel = expenseReviewPanel();

    visitPage('expenses/request', "{$panel['url']}/{$panel['request']->id}", $dark, $mobile)
        ->assertSee('En revisión')
        ->click('section[aria-labelledby="expense-lines"] li:has-text("Hospedaje") button:has-text("Rechazar")')
        ->assertSee('Rechazar comprobante de Hospedaje')
        ->type('[role=dialog] textarea', 'La foto no se lee.')
        ->click('[role=dialog] button[type=submit]')
        ->assertSee('Comprobante rechazado.')
        ->assertSeeIn('section[aria-labelledby="expense-lines"]', 'Motivo: La foto no se lee.')
        ->click('section[aria-labelledby="expense-lines"] li:has-text("Transporte") button:has-text("Aceptar")')
        ->assertSee('Comprobante aceptado.')
        ->assertSeeIn('section[aria-labelledby="expense-lines"] li:has-text("Transporte")', 'Aceptado')
        ->assertSee('En revisión')
        ->assertNoJavaScriptErrors()
        ->assertScript(cspViolations(), '[]');
})->with($looks);

it('marks an approved reimbursement paid', function (): void {
    $panel = expenseReviewPanel();
    $panel['request']->forceFill(['status' => RequestStatus::Approved])->save();
    ExpenseLine::query()->where('request_id', $panel['request']->id)->update(['status' => 'accepted']);

    visitPage('expenses/request', "{$panel['url']}/{$panel['request']->id}")
        ->click('Marcar como pagado')
        ->assertSee("¿Marcar como pagados \$3,350.00\u{A0}MXN a Ana Solís?")
        ->click('[role=dialog] button[type=submit]')
        ->assertSee('Reembolso marcado como pagado.')
        ->assertSee('Liquidada')
        ->assertDontSee('Marcar como pagado')
        ->assertNoJavaScriptErrors();

    expect($panel['request']->refresh()->status)->toBe(RequestStatus::Settled);
});

it('confirms the return of what was left over of an advance', function (bool $dark, bool $mobile): void {
    $panel = expenseRequestsPanel();
    $advance = $panel['request'];
    $advance->forceFill(['status' => RequestStatus::Approved, 'released_cents' => 5_000_00, 'released_at' => now(), 'proof_due_on' => '2026-11-25'])->save();
    ExpenseLine::query()->where('request_id', $advance->id)->update(['status' => 'accepted']);

    visitPage('expenses/request', "{$panel['url']}/{$advance->id}", $dark, $mobile)
        ->assertSee('Por devolver')
        ->assertSee('$800.00')
        ->assertDontSee('Marcar como pagado')
        ->click('Confirmar devolución')
        ->assertSee("¿Ana Solís devolvió \$800.00\u{A0}MXN?")
        ->click('[role=dialog] button[type=submit]')
        ->assertSee('Devolución confirmada.')
        ->assertSee('Liquidada')
        ->assertSee('Devuelto')
        ->assertNoJavaScriptErrors()
        ->assertScript(cspViolations(), '[]');

    expect($advance->refresh()->returned_cents)->toBe(800_00);
})->with($looks);

it('resolves an overdue advance with the payroll', function (bool $dark, bool $mobile): void {
    $panel = expenseRequestsPanel();
    $advance = $panel['request'];
    $advance->forceFill(['status' => RequestStatus::Released, 'released_cents' => 4_200_00, 'released_at' => '2026-10-20 18:00:00', 'proof_due_on' => '2026-11-03', 'overdue_at' => '2026-11-04 06:50:00'])->save();

    visitPage('expenses/request', "{$panel['url']}/{$advance->id}", $dark, $mobile)
        ->assertSee('Vencido')
        ->click('Resolver vencido')
        ->assertSee("Ana Solís no comprobó a tiempo su anticipo de \$4,200.00\u{A0}MXN.")
        ->click('[role=dialog] label:has-text("Descuento por nómina")')
        ->click('[role=dialog] button[type=submit]')
        ->assertSee('Anticipo vencido resuelto.')
        ->assertSee('Liquidada')
        ->assertSee('Descuento por nómina')
        ->assertDontSee('Resolver vencido')
        ->assertNoJavaScriptErrors()
        ->assertScript(cspViolations(), '[]');

    expect($advance->refresh()->overdue_resolution?->value)->toBe('payroll');
})->with($looks);
