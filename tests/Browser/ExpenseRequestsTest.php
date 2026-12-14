<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Expenses\Enums\RequestStatus;
use App\Modules\Expenses\Enums\SatStatus;
use App\Modules\Expenses\Models\ExpenseApproval;
use App\Modules\Expenses\Models\ExpenseCategory;
use App\Modules\Expenses\Models\ExpenseDraft;
use App\Modules\Expenses\Models\ExpenseLine;
use App\Modules\Expenses\Models\ExpensePolicy;
use App\Modules\Expenses\Models\ExpensePolicyCap;
use App\Modules\Expenses\Models\ExpenseRequest;
use App\Modules\Expenses\Support\CfdiReader;
use App\Modules\Organization\Models\Employee;
use App\Modules\Tenancy\Models\Tenant;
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
        // «Abiertas» first, with how many are not closed yet.
        ->assertScript('() => document.querySelector(\'nav[aria-label="Estado de las solicitudes"] a\').innerText.replace(/\\s+/g, " ").trim()', 'Abiertas 1')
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

// «Buscar factura por folio» (C-08): who has an invoice, read in the dialog without leaving the list; the name masked.
it('looks an invoice up by its folio: in a request, in someone\'s «Por enviar», nobody\'s, or not a folio', function (bool $dark, bool $mobile): void {
    $panel = expenseRequestsPanel();
    $caro = Employee::factory()->create(['tenant_id' => $panel['line']->tenant_id, 'name' => 'Caro Luz']);
    ExpenseDraft::factory()->invoiced('5F8E2A1C-3B4D-4E6F-9A7B-1C2D3E4F5A6B')->create(['tenant_id' => $panel['line']->tenant_id, 'employee_id' => $caro->id, 'category_id' => $panel['line']->category_id, 'created_at' => '2026-11-03 18:00:00']);
    $find = fn ($page, string $folio) => $page->clear('#invoice-folio')->type('#invoice-folio', $folio)->click('[role=dialog] button[type=submit]');

    $page = visitPage('expenses/requests', $panel['url'], $dark, $mobile)->click('Buscar factura por folio')->assertSee('Escribe el folio fiscal (UUID) de la factura');
    $find($page, 'A-1234')->assertSee('Escribe el folio fiscal (UUID) completo, como 5F8E2A1C-3B4D-4E6F-9A7B-1C2D3E4F5A6B.');
    $find($page, ' 6f0c6a40-1b7e-4b47-9a52-3d1e2f9a8c11 ')
        ->assertSee('Está en la solicitud de Ana Solís.')
        ->assertDontSee('Escribe el folio fiscal (UUID) completo')
        ->assertSee('Anticipo · Con contabilidad · Partida 1')
        ->assertAttribute('[role=dialog] [role=status] a', 'href', "/admin/acme/expenses/requests/{$panel['request']->id}")
        ->assertScript('() => document.querySelector("[role=dialog] [role=status] strong").classList.contains("ph-mask")', true);
    // With the dialog open and its answer on screen: no English, no errors, a finger can hit it, and axe finds nothing.
    pageIsHealthy($page, $mobile);
    $find($page, '5F8E2A1C-3B4D-4E6F-9A7B-1C2D3E4F5A6B')
        ->assertSee('Está en «Por enviar» de Caro Luz desde el 3 de noviembre de 2026.')
        ->assertScript('() => document.querySelector("[role=dialog] [role=status] strong").classList.contains("ph-mask")', true);
    $find($page, '0B6A1F2E-1C3D-4E5F-8A9B-0C1D2E3F4A5B')
        ->assertSee('Nadie la tiene; queda libre.')
        ->assertNoJavaScriptErrors()
        ->assertScript(cspViolations(), '[]');
})->with($looks);

// A phone reads the whole folio (36 characters) in its field, and the notice's icon stays beside its sentence, down to 320 px.
it('keeps the folio inside its field and the answer\'s icon beside its sentence on a narrow phone', function (int $width): void {
    $panel = expenseRequestsPanel();
    $page = visitPage('expenses/requests', $panel['url'])->resize($width, 900)->click('Buscar factura por folio')->assertSee('Escribe el folio fiscal (UUID) de la factura');
    $page->clear('#invoice-folio')->type('#invoice-folio', ' 6f0c6a40-1b7e-4b47-9a52-3d1e2f9a8c11 ')->click('[role=dialog] button[type=submit]')
        ->assertSee('Está en la solicitud de Ana Solís.')
        ->assertScript('() => { const field = document.querySelector("#invoice-folio"); return field.scrollWidth <= field.clientWidth; }', true)
        ->assertScript('() => { const icon = document.querySelector("[role=dialog] [data-slot=notice] svg").getBoundingClientRect(); const text = document.querySelector("[role=dialog] [data-slot=notice-text]").getBoundingClientRect(); return icon.right <= text.left && icon.top < text.bottom && icon.bottom > text.top; }', true)
        ->assertScript('() => document.documentElement.scrollWidth <= window.innerWidth', true)
        ->assertNoJavaScriptErrors();
})->with([375, 320]);

// Narrower than any phone sold: the notice has no room for its sentence at 12rem beside the icon, and the icon still goes with it.
it('never leaves the answer\'s icon alone on its row', function (): void {
    $panel = expenseRequestsPanel();
    $page = visitPage('expenses/requests', $panel['url'])->resize(280, 900)->click('Buscar factura por folio');
    $page->type('#invoice-folio', '6F0C6A40-1B7E-4B47-9A52-3D1E2F9A8C11')->click('[role=dialog] button[type=submit]')
        ->assertSee('Está en la solicitud de Ana Solís.')
        ->assertScript('() => { const icon = document.querySelector("[role=dialog] [data-slot=notice] svg").getBoundingClientRect(); const text = document.querySelector("[role=dialog] [data-slot=notice-text]").getBoundingClientRect(); return icon.right <= text.left && icon.top < text.bottom && icon.bottom > text.top; }', true);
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
        ->assertSeeIn('section[aria-labelledby="review-lines"]', 'Excede la política')
        ->assertSeeIn('section[aria-labelledby="review-lines"]', 'No está en el SAT')
        ->assertSeeIn('aside[aria-label="Comprobante abierto"]', "La factura es por \$10,403.20\u{A0}MXN")
        ->assertAttribute('aside[aria-label="Comprobante abierto"] a[aria-label="Descargar XML"]', 'href', "/admin/acme/expenses/requests/{$panel['request']->id}/lines/{$panel['line']->id}/xml")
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

    // The photos are on the disk: the review shows the one open.
    Storage::fake(config()->string('filesystems.expense_files'));
    $png = imagecreatetruecolor(40, 60);
    ob_start();
    imagepng($png);
    Storage::disk(config()->string('filesystems.expense_files'))->put('receipts/foto.png', (string) ob_get_clean());
    Storage::disk(config()->string('filesystems.expense_files'))->put('receipts/factura.pdf', "%PDF-1.4\n1 0 obj<</Type/Catalog/Pages 2 0 R>>endobj 2 0 obj<</Type/Pages/Kids[3 0 R]/Count 1>>endobj 3 0 obj<</Type/Page/Parent 2 0 R/MediaBox[0 0 200 200]>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF");

    foreach ([[$hotel, 3_000_00], [$taxi, 350_00]] as [$category, $cents]) {
        ExpenseLine::factory()->actual()->create(['tenant_id' => $request->tenant_id, 'request_id' => $request->id, 'category_id' => $category->id, 'amount_cents' => $cents, 'photo_path' => 'receipts/foto.png']);
    }

    $panel['line'] = ExpenseLine::query()->where('request_id', $request->id)->where('amount_cents', 3_000_00)->sole();

    return $panel;
}

it('reviews each receipt: rejects the hotel with its reason and accepts the taxi, moving between them without leaving the page', function (bool $dark, bool $mobile): void {
    $panel = expenseReviewPanel();
    $open = 'aside[aria-label="Comprobante abierto"]';

    visitPage('expenses/request', "{$panel['url']}/{$panel['request']->id}", $dark, $mobile)
        ->assertSee('En revisión')
        ->assertSee('Cuadre del reembolso')
        ->assertSee('0 de 2 revisados')
        ->assertSeeIn($open, 'Comprobante 1 de 2')
        ->assertSeeIn($open, 'Hospedaje')
        // The photo of the receipt open is shown inside the page, by the panel's address for it.
        ->assertAttributeContains("{$open} img", 'src', "/lines/{$panel['line']->id}/photo?inline=1")
        ->type("{$open} textarea[name=reason]", 'La foto no se lee.')
        ->click("{$open} button:has-text(\"Rechazar\")")
        ->assertSee('Comprobante rechazado.')
        ->assertSeeIn($open, 'La foto no se lee.')
        ->assertSee('1 de 2 revisados')
        ->click("{$open} button[aria-label=\"Comprobante siguiente\"]")
        ->assertSeeIn($open, 'Comprobante 2 de 2')
        ->assertSeeIn($open, 'Transporte')
        ->click("{$open} button:has-text(\"Aceptar\")")
        ->assertSee('Comprobante aceptado.')
        ->assertSeeIn('section[aria-labelledby="review-lines"] li:has-text("Transporte")', 'Aceptado')
        ->assertSee('En revisión')
        ->assertNoJavaScriptErrors()
        ->assertScript(cspViolations(), '[]');
})->with($looks);

it('accepts a receipt over its cap for the cap, says what is left over, and never offers it once the policy turns it off', function (): void {
    $panel = expenseReviewPanel();
    $hotel = ExpenseCategory::query()->where('name', 'Hospedaje')->sole();
    $policy = ExpensePolicy::factory()->create(['tenant_id' => $panel['request']->tenant_id]);
    ExpensePolicyCap::factory()->create(['tenant_id' => $panel['request']->tenant_id, 'policy_id' => $policy->id, 'category_id' => $hotel->id, 'max_cents' => 2_500_00]);
    $open = 'aside[aria-label="Comprobante abierto"]';

    visitPage('expenses/request', "{$panel['url']}/{$panel['request']->id}")
        ->assertSeeIn($open, "Tope de Hospedaje sin factura: \$2,500.00\u{A0}MXN. Se pasa por \$500.00\u{A0}MXN.")
        ->assertSeeIn($open, 'Aceptar todo')
        ->click("{$open} button:has-text(\"Aceptar \$2,500.00\")")
        ->assertSee("Comprobante aceptado por \$2,500.00\u{A0}MXN.")
        ->assertSeeIn('section[aria-labelledby="review-lines"] li:has-text("Hospedaje")', 'Aceptado hasta el tope')
        ->assertSeeIn($open, "Se reconocieron \$2,500.00\u{A0}MXN de \$3,000.00\u{A0}MXN")
        ->assertSeeIn('section[aria-labelledby="review-balance"]', '$2,500.00')
        ->assertNoJavaScriptErrors();

    expect($panel['line']->refresh()->accepted_cents)->toBe(2_500_00);

    $policy->update(['accept_up_to_cap' => false]);
    $taxi = ExpenseLine::query()->where('request_id', $panel['request']->id)->where('amount_cents', 350_00)->sole();
    $taxi->forceFill(['amount_cents' => 3_000_00, 'category_id' => $hotel->id])->save();

    visitPage('expenses/request', "{$panel['url']}/{$panel['request']->id}")
        ->assertSeeIn($open, 'Excede')
        ->assertDontSee('Aceptar $2,500.00')
        ->assertDontSee('Aceptar todo')
        ->assertNoJavaScriptErrors();
});

it('opens a receipt at its full size: its PDF, the text of its XML, what the SAT said and the invoice against what is claimed', function (bool $dark, bool $mobile): void {
    $panel = expenseReviewPanel();
    $line = $panel['line'];
    $line->forceFill([
        'cfdi_uuid' => '6f1c2d8a-5b0e-4c1f-9a7e-3d2b1c0fa92e', 'issuer_rfc' => 'FIM980312AB4', 'issuer_name' => 'Fiesta Inn Monterrey Valle', 'receiver_rfc' => 'XAXX010101000',
        'cfdi_total_cents' => 3_968_28, 'xml_path' => 'receipts/factura.xml', 'pdf_path' => 'receipts/factura.pdf', 'photo_path' => null, 'deductible' => true,
        'sat_status' => SatStatus::Valid, 'sat_checked_at' => '2026-11-04 16:14:00',
    ])->save();
    Storage::disk(config()->string('filesystems.expense_files'))->put('receipts/factura.xml', '<cfdi:Comprobante Total="3968.28"/>');

    visitPage('expenses/request', "{$panel['url']}/{$panel['request']->id}", $dark, $mobile)
        ->assertAttributeContains('aside[aria-label="Comprobante abierto"] iframe', 'src', "/lines/{$line->id}/pdf?inline=1")
        ->click('Ver en grande')
        ->assertSeeIn('[role=dialog]', 'Factura de Fiesta Inn Monterrey Valle')
        ->assertSeeIn('[role=dialog]', 'Vigente en el SAT')
        ->assertSeeIn('[role=dialog]', 'Consultado el')
        ->assertSeeIn('[role=dialog]', 'FIM980312AB4')
        ->assertSeeIn('[role=dialog]', '6F1C2D8A-5B0E-4C1F-9A7E-3D2B1C0FA92E')
        ->assertSeeIn('[role=dialog]', "\$3,968.28\u{A0}MXN")
        ->assertSeeIn('[role=dialog]', "\$3,000.00\u{A0}MXN")
        ->assertAttributeContains('[role=dialog] iframe', 'src', "/lines/{$line->id}/pdf?inline=1")
        ->assertAttributeContains('[role=dialog] a:has-text("Descargar")', 'href', "/lines/{$line->id}/pdf")
        ->click('[role=dialog] button:has-text("XML")')
        ->assertSeeIn('[role=dialog] pre', '<cfdi:Comprobante Total="3968.28"/>')
        ->assertAttributeContains('[role=dialog] a:has-text("Descargar")', 'href', "/lines/{$line->id}/xml")
        ->assertSeeIn('[role=dialog]', 'Aceptar $3,000.00')
        // Behind the viewer the page is blurred, as behind every dialog.
        ->assertScript('() => getComputedStyle(document.querySelector("[data-slot=dialog-overlay]")).backdropFilter', 'blur(4px)')
        ->assertNoJavaScriptErrors()
        ->assertScript(cspViolations(), '[]');
})->with($looks);

/** The receipt of the hotel of the review with the invoice of the hotel of CDMX (IVA 16 % and ISH) read as the reader reads it. */
function expenseTaxedReview(): array
{
    $panel = expenseReviewPanel();
    $facts = CfdiReader::read((string) file_get_contents(__DIR__.'/../Fixtures/expenses/cfdi40-hotel.xml'));
    $panel['line']->forceFill([
        'cfdi_uuid' => strtolower($facts->uuid), 'issuer_rfc' => $facts->issuerRfc, 'issuer_name' => $facts->issuerName, 'receiver_rfc' => $facts->receiverRfc,
        'cfdi_total_cents' => $facts->totalCents, 'cfdi' => $facts->breakdown?->toArray(), 'xml_path' => 'receipts/factura.xml', 'deductible' => true, 'spent_on' => '2026-11-04',
    ])->save();

    return $panel;
}

it('shows the taxes of the invoice beside its receipt and in the viewer: the IVA with its base, the ISH by its name, how it was paid and the notices', function (bool $dark, int $width): void {
    $panel = expenseTaxedReview();
    $open = 'aside[aria-label="Comprobante abierto"]';
    $taxes = 'section:has(> h3:has-text("Impuestos de la factura"))';
    $rows = fn (string $scope): string => "() => [...document.querySelectorAll('{$scope} dl[aria-label=\"Importes de la factura\"] > div')].map((row) => row.innerText.replace(/\\s+/g, ' ').trim())";
    // Every amount stays on one line, at the right of its box, inside it.
    $fits = fn (string $scope): string => "() => [...document.querySelectorAll('{$scope} dl[aria-label=\"Importes de la factura\"] dd')].every((amount) => { const box = amount.closest('dl').getBoundingClientRect(); const own = amount.getBoundingClientRect(); return own.height < 30 && own.right <= box.right + 0.5 && Math.abs(own.right - box.right) < 1; })";

    resizeTo(visitPage('expenses/request', "{$panel['url']}/{$panel['request']->id}", $dark), $width)
        ->assertSeeIn($open, 'Impuestos de la factura')
        ->assertScript($rows($open), ['Subtotal $3,820.00', 'IVA 16 % Base $3,820.00 $611.20', 'ISH $126.00'])
        ->assertSeeIn("{$open} {$taxes}", '04 · Tarjeta de crédito')
        ->assertSeeIn("{$open} {$taxes}", 'G03 · Gastos en general')
        ->assertSeeIn("{$open} ul[aria-label=\"Avisos para contabilidad\"]", 'Consumo en restaurante')
        ->assertScript($fits($open), true)
        ->assertScript('() => document.documentElement.scrollWidth <= window.innerWidth', true)
        ->click('Ver en grande')
        ->assertScript($rows('[role=dialog]'), ['Subtotal $3,820.00', 'IVA 16 % Base $3,820.00 $611.20', 'ISH $126.00'])
        ->assertSeeIn("[role=dialog] {$taxes}", 'PUE · Pago en una sola exhibición')
        ->assertScript($fits('[role=dialog]'), true)
        ->assertNoJavaScriptErrors()
        ->assertScript(cspViolations(), '[]');
})->with([
    'light, phone' => [false, 375],
    'dark, phone' => [true, 375],
    'light, tablet' => [false, 768],
    'dark, desktop' => [true, 1350],
    'light, desktop' => [false, 1350],
]);

// C-27: what the company paid is never set against what was given, and its card's invoice of another form is told.
it('tells accounting how each receipt was paid, sets apart what the company paid and tells a card invoice of another form', function (bool $dark, int $width): void {
    $panel = expenseTaxedReview();
    $panel['request']->forceFill(['kind' => 'advance', 'released_cents' => 5_000_00])->save();
    $facts = CfdiReader::read(strtr((string) file_get_contents(__DIR__.'/../Fixtures/expenses/cfdi40-hotel.xml'), ['FormaPago="04"' => 'FormaPago="03"']));
    $panel['line']->forceFill(['paid_with' => 'company_card', 'cfdi' => $facts->breakdown?->toArray()])->save();
    ExpenseLine::query()->where('request_id', $panel['request']->id)->whereKeyNot($panel['line']->id)->update(['paid_with' => 'company_wallet']);
    $open = 'aside[aria-label="Comprobante abierto"]';

    resizeTo(visitPage('expenses/request', "{$panel['url']}/{$panel['request']->id}", $dark), $width)
        ->assertSee('Cuadre del anticipo')
        ->assertSeeIn('section[aria-labelledby="review-balance"]', 'Pagó la empresa')
        ->assertSeeIn('section[aria-labelledby="review-balance"]', '$3,350.00')
        ->assertScript("() => [...document.querySelectorAll('{$open} dd')].some((fact) => fact.textContent === 'Tarjeta de la empresa')", true)
        ->assertSeeIn("{$open} ul[aria-label=\"Avisos para contabilidad\"]", 'Pagado con la tarjeta de la empresa, pero la factura dice forma de pago 03')
        ->click("{$open} button[aria-label=\"Comprobante siguiente\"]")
        ->assertScript("() => [...document.querySelectorAll('{$open} dd')].some((fact) => fact.textContent === 'Monedero de la empresa: concíliese con el estado de cuenta')", true)
        ->assertScript('() => document.documentElement.scrollWidth <= window.innerWidth', true)
        ->assertNoJavaScriptErrors()
        ->assertScript(cspViolations(), '[]');
})->with([
    'light, phone' => [false, 375],
    'dark, desktop' => [true, 1350],
]);

// C-10: while the SAT check is off, an invoice carries no mark; it is never called a receipt without invoice.
it('never says an invoice the SAT was not asked about has no invoice', function (): void {
    $panel = expenseReviewPanel();
    $line = $panel['line'];
    $line->forceFill([
        'cfdi_uuid' => '6f1c2d8a-5b0e-4c1f-9a7e-3d2b1c0fa92e', 'issuer_rfc' => 'FIM980312AB4', 'issuer_name' => 'Fiesta Inn Monterrey Valle', 'receiver_rfc' => 'XAXX010101000',
        'cfdi_total_cents' => 3_968_28, 'xml_path' => 'receipts/factura.xml', 'pdf_path' => 'receipts/factura.pdf', 'photo_path' => null, 'deductible' => true, 'sat_status' => null,
    ])->save();

    visitPage('expenses/request', "{$panel['url']}/{$panel['request']->id}")
        ->click('Ver en grande')
        ->assertSeeIn('[role=dialog]', 'Factura de Fiesta Inn Monterrey Valle')
        ->assertDontSeeIn('[role=dialog]', 'Sin factura')
        ->assertDontSeeIn('[role=dialog]', 'Validación del SAT')
        ->assertNoJavaScriptErrors();
});

it('lays the review in two columns where they fit and in one on a narrow page, never spilling out of the page', function (int $width, bool $columns): void {
    $panel = expenseReviewPanel();

    resizeTo(visitPage('expenses/request', "{$panel['url']}/{$panel['request']->id}"), $width)
        ->assertScript('() => { const list = document.querySelector("section[aria-labelledby=review-lines]").getBoundingClientRect(); const open = document.querySelector("aside[aria-label=\'Comprobante abierto\']").getBoundingClientRect(); return open.left >= list.right; }', $columns)
        ->assertScript('() => document.documentElement.scrollWidth <= window.innerWidth', true)
        ->assertScript('() => [...document.querySelectorAll("section[aria-labelledby=review-balance] dd span")].every((amount) => amount.getBoundingClientRect().height < 30)', true);
})->with([
    'a phone' => [375, false],
    'a tablet' => [768, false],
    'a laptop' => [1024, false],
    'a desktop' => [1350, true],
    'a wide screen' => [2000, true],
]);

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
        ->assertSee('A Ana le sobraron $800.00 del anticipo')
        ->assertSeeIn('section[aria-labelledby=case-next]', 'Contabilidad confirma que lo recibió')
        ->assertSee('En qué se fue')
        ->assertDontSee('Marcar como pagado')
        ->click('Confirmar devolución')
        ->assertSee("¿Ana Solís devolvió \$800.00\u{A0}MXN?")
        ->click('[role=dialog] button[type=submit]')
        ->assertSee('Devolución confirmada.')
        ->assertSee('Liquidada')
        ->assertSee('Devuelto')
        ->assertSee('Devolvió $800.00 y el anticipo quedó liquidado.')
        ->assertSeeIn('section[aria-labelledby=case-next]', 'Contabilidad confirmó que lo recibió')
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
        ->assertSee('Ana no comprobó $4,200.00 a tiempo')
        ->assertSee('Falta comprobar')
        ->assertSeeIn('section[aria-labelledby=case-next]', 'Contabilidad registra cómo se resolvió')
        ->click('Resolver vencido')
        ->assertSee("Ana Solís no comprobó a tiempo su anticipo de \$4,200.00\u{A0}MXN.")
        ->click('[role=dialog] label:has-text("Descuento por nómina")')
        ->click('[role=dialog] button[type=submit]')
        ->assertSee('Anticipo vencido resuelto.')
        ->assertSee('Liquidada')
        ->assertSee('Descuento por nómina')
        ->assertSeeIn('section[aria-labelledby=case-next]', 'Se resolvió: Descuento por nómina')
        ->assertDontSee('Resolver vencido')
        ->assertNoJavaScriptErrors()
        ->assertScript(cspViolations(), '[]');

    expect($advance->refresh()->overdue_resolution?->value)->toBe('payroll');
})->with($looks);

/**
 * Ana's advance of $3,500.00, settled on 4 November with $4,200.00 of hotel accepted, and the reimbursement of the $700.00
 * missing with Beto since that day.
 *
 * @return array{url: string, advance: ExpenseRequest, reimbursement: ExpenseRequest}
 */
function expenseShortfallPanel(): array
{
    $panel = expenseRequestsPanel();
    $advance = $panel['request'];
    $advance->forceFill(['status' => RequestStatus::Settled, 'released_cents' => 3_500_00, 'released_at' => '2026-10-20 18:00:00', 'proof_due_on' => '2026-11-03', 'settled_at' => '2026-11-04 18:00:00'])->save();
    ExpenseLine::query()->where('request_id', $advance->id)->update(['status' => 'accepted', 'description' => 'Hotel junto a la planta']);
    $reimbursement = ExpenseRequest::factory()->reimbursement()->status(RequestStatus::AwaitingManager)->create([
        'tenant_id' => $advance->tenant_id, 'employee_id' => $advance->employee_id, 'parent_request_id' => $advance->id, 'amount_cents' => 700_00,
        'approver_employee_id' => Employee::query()->where('name', 'Beto Ruiz')->sole()->id, 'step_started_on' => '2026-11-04', 'created_at' => '2026-11-04 18:00:00',
    ]);

    return ['url' => $panel['url'], 'advance' => $advance, 'reimbursement' => $reimbursement];
}

it('tells an advance that ran out: how much more was spent, where it went and where its reimbursement goes', function (bool $dark, bool $mobile): void {
    $panel = expenseShortfallPanel();

    visitPage('expenses/request', "{$panel['url']}/{$panel['advance']->id}", $dark, $mobile)
        ->assertSee('Qué pasó')
        ->assertSee('Ana gastó $700.00 más de lo que se le entregó')
        ->assertSee('Se le entregó')
        ->assertSee('Comprobó y se aceptó')
        ->assertSee('Le falta recibir')
        ->assertSee('En qué se fue')
        ->assertSee('1 comprobante aceptado')
        ->assertSee('Hospedaje: Hotel junto a la planta')
        ->assertSeeIn('section[aria-labelledby=case-next]', 'Reembolso de $700.00 creado')
        ->assertSeeIn('section[aria-labelledby=case-next] [aria-current=step]', 'Con su jefe, Beto Ruiz')
        ->assertSeeIn('section[aria-labelledby=case-next] [aria-current=step]', 'si no contesta en 3 días hábiles, sube al siguiente')
        ->assertSeeIn('section[aria-labelledby=case-next]', 'Contabilidad lo paga')
        ->assertNoJavaScriptErrors()
        ->assertScript(cspViolations(), '[]')
        ->click('a:has-text("Ver el reembolso")')
        ->assertSee('Es el faltante de un anticipo.')
        ->assertDontSee('Qué pasó')
        ->assertNoJavaScriptErrors();
})->with($looks);

// Why a receipt went past the policy, in the person's words, wherever accounting decides on it (C-17).
it('shows why a receipt went past the policy in its review', function (bool $dark): void {
    $review = expenseReviewPanel();
    $review['line']->forceFill(['exceeds_policy' => true, 'overrun_reason' => 'Solo quedaba la suite.'])->save();

    visitPage('expenses/request', "{$review['url']}/{$review['request']->id}", $dark)
        ->assertSeeIn('aside[aria-label="Comprobante abierto"]', 'Por qué se pasó')
        ->assertSeeIn('aside[aria-label="Comprobante abierto"]', 'Solo quedaba la suite.')
        ->assertNoJavaScriptErrors();
})->with(['light' => [false], 'dark' => [true]]);

it('says why a receipt went past the policy in the case of an advance that ran out, and what it was only without that', function (bool $dark): void {
    $panel = expenseShortfallPanel();
    ExpenseLine::query()->where('request_id', $panel['advance']->id)->update(['exceeds_policy' => true, 'overrun_reason' => 'Era la única habitación libre']);

    visitPage('expenses/request', "{$panel['url']}/{$panel['advance']->id}", $dark)
        ->assertSee('Hospedaje: Era la única habitación libre')
        ->assertDontSee('Hospedaje: Hotel junto a la planta')
        ->assertNoJavaScriptErrors();
})->with(['light' => [false], 'dark' => [true]]);

it('lays every case on the page without spilling out of it nor splitting an amount', function (int $width): void {
    $panel = expenseShortfallPanel();

    resizeTo(visitPage('expenses/request', "{$panel['url']}/{$panel['advance']->id}"), $width)
        ->assertSee('Ana gastó $700.00 más de lo que se le entregó')
        ->assertScript('() => document.documentElement.scrollWidth <= window.innerWidth', true)
        ->assertScript('() => [...document.querySelectorAll("section[aria-labelledby=case-headline] .whitespace-nowrap")].every((amount) => amount.getBoundingClientRect().height < 30)', true)
        ->assertScript('() => [...document.querySelectorAll("main section.card")].every((card) => card.scrollWidth <= card.clientWidth)', true);
})->with(['a phone' => [375], 'a tablet' => [768], 'a laptop' => [1024], 'a desktop' => [1350], 'a wide screen' => [2000]]);

/**
 * The one signed in to the panel as someone of the company on its roster (C-29): accounting undoes only what it did not
 * ask for, and whom the roster cannot tell apart may have asked for anything.
 */
function onTheRoster(ExpenseRequest $request): void
{
    $user = auth()->user();
    assert($user instanceof User);
    Employee::factory()->create(['tenant_id' => $request->tenant_id, 'name' => 'Carla Contreras', 'email' => $user->email]);
}

// Accounting undoes its decision on a receipt with a reason (lienzo AjDeshacer, C-29): it goes back to «Por revisar» and stays
// in the history of the panel; the person is not told.
it('undoes the acceptance of a receipt with its reason and keeps it in the history', function (bool $dark, bool $mobile): void {
    $panel = expenseReviewPanel();
    $panel['request']->forceFill(['status' => RequestStatus::Approved])->save();
    ExpenseLine::query()->where('request_id', $panel['request']->id)->update(['status' => 'accepted', 'reviewed_at' => now()]);
    $open = 'aside[aria-label="Comprobante abierto"]';
    onTheRoster($panel['request']);

    visitPage('expenses/request', "{$panel['url']}/{$panel['request']->id}", $dark, $mobile)
        ->click("{$open} button:has-text(\"Deshacer\")")
        ->assertSee('¿Deshacer la decisión sobre Hospedaje?')
        ->assertSee('Hospedaje vuelve a «Por revisar» y la solicitud deja de estar lista para pagar. Solo lo ve contabilidad: la persona no recibe aviso.')
        ->assertSee('Queda en el historial del panel con su nombre y la hora.')
        ->type('[role=dialog] textarea[name=reason]', 'Me equivoqué de tope.')
        ->click('[role=dialog] button:has-text("Deshacer decisión")')
        ->assertSee('Revisión deshecha: el comprobante vuelve a «Por revisar».')
        ->assertSee('En revisión')
        ->assertSeeIn('section[aria-labelledby="expense-history"]', 'Aceptación del comprobante de Hospedaje')
        ->assertSeeIn('section[aria-labelledby="expense-history"]', 'Motivo: Me equivoqué de tope.')
        ->assertNoJavaScriptErrors()
        ->assertScript(cspViolations(), '[]');

    expect($panel['line']->refresh()->status->value)->toBe('pending');
})->with($looks);

it('undoes a payment marked by mistake, and asks for a reason before anything changes', function (): void {
    $panel = expenseReviewPanel();
    $panel['request']->forceFill(['status' => RequestStatus::Settled, 'settled_by' => 'paid', 'settled_at' => now()])->save();
    ExpenseLine::query()->where('request_id', $panel['request']->id)->update(['status' => 'accepted', 'reviewed_at' => now()]);
    onTheRoster($panel['request']);

    visitPage('expenses/request', "{$panel['url']}/{$panel['request']->id}")
        ->click('Deshacer pago')
        ->assertSee('¿Deshacer el pago del reembolso?')
        ->click('[role=dialog] button:has-text("Deshacer decisión")')
        ->assertSee('Liquidada')
        ->type('[role=dialog] textarea[name=reason]', 'Se marcó antes de la transferencia.')
        ->click('[role=dialog] button:has-text("Deshacer decisión")')
        ->assertSee('Pago deshecho.')
        ->assertSee('Marcar como pagado')
        ->assertSeeIn('section[aria-labelledby="expense-history"]', 'Pago del reembolso')
        ->assertNoJavaScriptErrors();

    expect($panel['request']->refresh()->status)->toBe(RequestStatus::Approved);
});
