<?php

declare(strict_types=1);

use App\Models\AuditEntry;
use App\Modules\Expenses\Enums\LineStatus;
use App\Modules\Expenses\Enums\RequestStatus;
use App\Modules\Expenses\Models\ExpenseCategory;
use App\Modules\Expenses\Models\ExpenseLine;
use App\Modules\Expenses\Models\ExpenseRequest;
use App\Modules\Expenses\Models\ExpenseSetting;
use App\Modules\Expenses\Support\CfdiReader;
use App\Modules\Expenses\Support\InvoicesCsv;
use App\Modules\Organization\Models\Employee;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;
use App\Modules\Tenancy\Support\RoutePermissions;
use Illuminate\Support\Facades\Queue;

mutates(InvoicesCsv::class);

// «Facturas para contabilidad» (decisión 2 de Victor): one row per invoice of the dashboard's period and filters, with
// every tax of investigación §5.c and its notices in words; the CSV of the dashboard stays as it is.

beforeEach(function (): void {
    $this->tenant = Tenant::factory()->create(['slug' => 'acme']);
    workIn($this->tenant);
    $this->travelTo('2026-11-20 18:00:00');
    Queue::fake();
    $this->north = WorkCenter::factory()->for($this->tenant)->create(['name' => 'Planta Norte']);
    $this->ana = Employee::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'Ana Solís', 'work_center_id' => $this->north->id]);
    $this->hotel = ExpenseCategory::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'Hospedaje']);
    $this->food = ExpenseCategory::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'Alimentos']);
    $this->request = ExpenseRequest::factory()->reimbursement()->status(RequestStatus::InReview)->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id]);
});

/** @param  array<string, string>  $replace */
function csvInvoice(ExpenseRequest $request, ExpenseCategory $category, string $fixture, string $day, array $replace = [], array $attributes = []): ExpenseLine
{
    $facts = CfdiReader::read(strtr((string) file_get_contents(__DIR__."/../../Fixtures/expenses/{$fixture}.xml"), $replace));

    return ExpenseLine::factory()->invoiced(strtolower($facts->uuid))->create(['tenant_id' => $request->tenant_id, 'request_id' => $request->id, 'category_id' => $category->id,
        'amount_cents' => $facts->totalCents, 'issuer_rfc' => $facts->issuerRfc, 'issuer_name' => $facts->issuerName, 'cfdi_total_cents' => $facts->totalCents, 'spent_on' => $day, 'cfdi' => $facts->breakdown?->toArray(), ...$attributes]);
}

/** @return list<array<string, string>> the rows by their header */
function invoiceRows(string $content): array
{
    $lines = explode("\n", rtrim($content, "\n"));
    $header = str_getcsv(substr(array_shift($lines), 3), escape: '');

    return array_map(fn (string $line): array => array_combine($header, str_getcsv($line, escape: '')), $lines);
}

it('exports one row per invoice of the period with the taxes accounting books, as a spreadsheet opens it, and keeps it in the audit trail', function (): void {
    csvInvoice($this->request, $this->hotel, 'cfdi40-hotel', '2026-11-10');
    csvInvoice($this->request, $this->food, 'cfdi40-fees', '2026-11-13');
    $this->actingAs(ownerOf($this->tenant));

    $response = $this->get(route('tenant.expenses.invoices-export', $this->tenant))
        ->assertOk()
        ->assertHeader('Content-Type', 'text/csv; charset=UTF-8')
        ->assertDownload('facturas-2026-11-01-2026-11-30.csv');
    $content = $response->streamedContent();
    $rows = invoiceRows($content);

    expect($content)->toStartWith("\u{FEFF}UUID,Versión CFDI,Fecha,Serie,Folio,RFC emisor,Nombre emisor,Régimen emisor,Uso CFDI,Forma de pago,Método de pago,Moneda,Subtotal,Descuento,Base IVA 16 %,IVA 16 %,Base IVA 8 %,IVA 8 %,Base IVA 0 %,Base exenta,No objeto de impuesto,IEPS trasladado,Total trasladados federales,ISR retenido,IVA retenido,IEPS retenido,Total retenidos federales,Impuesto sobre hospedaje,Otros traslados locales,Retenciones locales,TUA,Otros cargos aerolínea,Propina detectada,Permiso combustible,Total,Avisos,Otros impuestos (detalle),Pagado con,Estado,Solicitud\n")
        ->and($rows)->toHaveCount(2)
        ->and($rows[0])->toMatchArray([
            'UUID' => '5F7A9B1C-6D8E-4F0A-8B3C-4D5E6F7A8B05', 'Versión CFDI' => '4.0', 'Fecha' => '2026-11-13', 'Serie' => 'A', 'Folio' => '17', 'RFC emisor' => 'FIFP800101IJ6',
            'Nombre emisor' => 'INSTRUCTOR FICTICIO', 'Régimen emisor' => '612', 'Uso CFDI' => 'G03', 'Forma de pago' => '03', 'Método de pago' => 'PUE', 'Moneda' => 'MXN',
            'Subtotal' => '3000.00', 'Descuento' => '', 'Base IVA 16 %' => '3000.00', 'IVA 16 %' => '480.00', 'Total trasladados federales' => '480.00',
            'ISR retenido' => '300.00', 'IVA retenido' => '320.00', 'IEPS retenido' => '0.00', 'Total retenidos federales' => '620.00', 'Total' => '2860.00',
            'Avisos' => 'Trae retenciones: la empresa debe enterarlas, y se paga el total, no el subtotal más el IVA.', 'Pagado con' => 'Su dinero o el anticipo', 'Estado' => 'Por revisar', 'Solicitud' => $this->request->id,
        ])
        ->and($rows[1])->toMatchArray([
            'UUID' => '1B3C5D7E-2F4A-4B6C-8D9E-0A1B2C3D4E01', 'Subtotal' => '3820.00', 'Base IVA 16 %' => '3820.00', 'IVA 16 %' => '611.20', 'Impuesto sobre hospedaje' => '126.00',
            'Otros traslados locales' => '0.00', 'Retenciones locales' => '0.00', 'TUA' => '0.00', 'Total' => '4557.20',
            'Avisos' => 'Consumo en restaurante: fuera de viáticos solo se deduce el 8.5 %, y pagado con tarjeta.',
        ]);

    $entry = AuditEntry::query()->sole();
    expect($entry->event)->toBe('expenses.invoices_exported')
        ->and($entry->metadata)->toEqual(['from' => '2026-11-01', 'to' => '2026-11-30', 'work_center_id' => null, 'area_id' => null, 'employee_id' => null, 'category_id' => null, 'project_id' => null]);
});

it('exports the border, the flight, the tip and the fuel with every column of their own, and the notices of a day of food', function (): void {
    csvInvoice($this->request, $this->food, 'cfdi40-border', '2026-11-14');
    csvInvoice($this->request, $this->hotel, 'cfdi40-flight', '2026-11-09');
    csvInvoice($this->request, $this->food, 'cfdi40-restaurant-tip', '2026-11-14');
    csvInvoice($this->request, $this->hotel, 'cfdi40-fuel', '2026-11-12', ['<cfdi:Traslado Base="862.07"' => '<cfdi:Traslado Base="40.000000" Impuesto="003" TipoFactor="Cuota" TasaOCuota="5.657900" Importe="226.32"/><cfdi:Traslado Base="862.07"']);

    $rows = collect(invoiceRows($this->actingAs(ownerOf($this->tenant))->get(route('tenant.expenses.invoices-export', $this->tenant))->streamedContent()))->keyBy('Folio');
    $food = 'Alimentos de ese día por $2,150.00: la ley del ISR deduce hasta $750.00 diarios por persona.';

    expect($rows['902'])->toMatchArray(['Descuento' => '100.00', 'Base IVA 8 %' => '900.00', 'IVA 8 %' => '72.00', 'Base IVA 0 %' => '50.00', 'IVA 16 %' => '0.00',
        'Avisos' => "IVA de 8 % (región fronteriza).; Consumo en restaurante: fuera de viáticos solo se deduce el 8.5 %, y pagado con tarjeta.; {$food}"])
        ->and($rows['778120'])->toMatchArray(['TUA' => '520.00', 'Otros cargos aerolínea' => '150.00', 'Avisos' => 'Boleto con TUA y cargos de aerolínea (informativo).'])
        ->and($rows['310'])->toMatchArray(['No objeto de impuesto' => '150.00', 'Propina detectada' => '150.00'])
        ->and($rows['310']['Avisos'])->toEndWith($food)
        ->and($rows['88231'])->toMatchArray(['Permiso combustible' => 'PL/00000/EXP/ES/2015-000123', 'IEPS trasladado' => '226.32', 'Otros impuestos (detalle)' => 'IEPS cuota 5.6579: 226.32']);
});

// What the company card paid counts in the CSV as every invoice, says it, and tells when its invoice is not of a card (C-27).
it('says which invoices the company card paid, and when one says another form of payment', function (): void {
    csvInvoice($this->request, $this->hotel, 'cfdi40-hotel', '2026-11-10', attributes: ['paid_with' => 'company_card']);
    csvInvoice($this->request, $this->food, 'cfdi40-fees', '2026-11-13', attributes: ['paid_with' => 'company_card']);

    $rows = collect(invoiceRows($this->actingAs(ownerOf($this->tenant))->get(route('tenant.expenses.invoices-export', $this->tenant))->streamedContent()))->keyBy('Folio');

    expect($rows->pluck('Pagado con')->unique()->all())->toBe(['Tarjeta de la empresa'])
        ->and($rows['17']['Avisos'])->toEndWith('Pagado con la tarjeta de la empresa, pero la factura dice forma de pago 03 · Transferencia electrónica: se esperaba 04 (tarjeta de crédito) o 28 (tarjeta de débito).')
        ->and($rows->first(fn (array $row): bool => $row['Folio'] !== '17')['Avisos'] ?? null)->not->toContain('tarjeta de la empresa');
});

it('leaves out a receipt without invoice, a rejected one, a voided one and one outside the period, and follows the filters of the dashboard', function (): void {
    csvInvoice($this->request, $this->hotel, 'cfdi40-hotel', '2026-11-10');
    csvInvoice($this->request, $this->food, 'cfdi40-fees', '2026-11-13', attributes: ['status' => LineStatus::Rejected, 'rejection_reason' => 'No es del viaje.']);
    csvInvoice($this->request, $this->food, 'cfdi40-flight', '2026-11-09', attributes: ['voided_at' => now()]);
    csvInvoice($this->request, $this->food, 'cfdi40-fuel', '2026-10-31');
    ExpenseLine::factory()->actual()->create(['tenant_id' => $this->tenant->id, 'request_id' => $this->request->id, 'category_id' => $this->food->id, 'spent_on' => '2026-11-11', 'photo_path' => 'receipts/t.jpg']);
    csvInvoice($this->request, $this->food, 'cfdi40-border', '2026-11-14', attributes: ['status' => LineStatus::Accepted]);
    $this->actingAs(ownerOf($this->tenant));

    $folios = fn (array $filters): array => array_column(invoiceRows($this->get(route('tenant.expenses.invoices-export', [$this->tenant, ...$filters]))->streamedContent()), 'Folio');

    expect($folios([]))->toBe(['902', '5521'])
        ->and($folios(['category' => $this->hotel->id]))->toBe(['5521'])
        ->and($folios(['center' => $this->north->id]))->toBe(['902', '5521'])
        ->and($folios(['center' => WorkCenter::factory()->for($this->tenant)->create()->id]))->toBe([])
        ->and(invoiceRows($this->get(route('tenant.expenses.invoices-export', $this->tenant))->streamedContent())[0]['Estado'])->toBe('Aceptado');
});

it('says nothing of the caps of the LISR once the company turns them off', function (): void {
    ExpenseSetting::query()->create(['tenant_id' => $this->tenant->id, 'isr_cap_warnings' => false]);
    csvInvoice($this->request, $this->food, 'cfdi40-restaurant-tip', '2026-11-14', ['Importe="1250.00"' => 'Importe="2250.00"']);

    expect(invoiceRows($this->actingAs(ownerOf($this->tenant))->get(route('tenant.expenses.invoices-export', $this->tenant))->streamedContent())[0]['Avisos'])
        ->toBe('Propina incluida en la factura: no causa IVA.');
});

it('never lets the name of an issuer nor of a local tax run as a formula', function (): void {
    csvInvoice($this->request, $this->hotel, 'cfdi40-hotel', '2026-11-10', ['Nombre="HOTEL FICTICIO CENTRO"' => 'Nombre="=HYPERLINK(&quot;http://x&quot;)"']);

    expect($this->actingAs(ownerOf($this->tenant))->get(route('tenant.expenses.invoices-export', $this->tenant))->streamedContent())->toContain(',"\'=HYPERLINK(""http://x"")",');
});

it('exports an invoice read before its taxes were kept with what the line knows of it', function (): void {
    ExpenseLine::factory()->invoiced('6f0c6a40-1b7e-4b47-9a52-3d1e2f9a8c11')->create(['tenant_id' => $this->tenant->id, 'request_id' => $this->request->id, 'category_id' => $this->hotel->id, 'spent_on' => '2026-11-10']);

    expect(invoiceRows($this->actingAs(ownerOf($this->tenant))->get(route('tenant.expenses.invoices-export', $this->tenant))->streamedContent())[0])
        ->toMatchArray(['UUID' => '6F0C6A40-1B7E-4B47-9A52-3D1E2F9A8C11', 'RFC emisor' => 'AAA010101AAA', 'Total' => '10403.20', 'Subtotal' => '', 'IVA 16 %' => '', 'Avisos' => '', 'Moneda' => 'MXN']);
});

it('lets only whoever manages Gastos export the invoices: who only views or decides gets a 403', function (TenantRole $role): void {
    expect(RoutePermissions::for('tenant.expenses.invoices-export'))->toBe('manage-expenses');

    $this->actingAs(memberOf($this->tenant, $role))->get(route('tenant.expenses.invoices-export', $this->tenant))->assertForbidden();

    expect(AuditEntry::query()->count())->toBe(0);
})->with([TenantRole::Viewer, TenantRole::Accounting]);

it('never exports the invoices of another company', function (): void {
    csvInvoice($this->request, $this->hotel, 'cfdi40-hotel', '2026-11-10');
    $other = Tenant::factory()->create();

    $response = $this->actingAs(ownerOf($other))->get(route('tenant.expenses.invoices-export', $other))->assertOk();

    expect(invoiceRows($response->streamedContent()))->toBe([]);
});
