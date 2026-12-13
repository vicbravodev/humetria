<?php

declare(strict_types=1);

use App\Modules\Expenses\Actions\ReadInvoice;
use App\Modules\Expenses\Data\InvoiceReading;
use App\Modules\Expenses\Models\ExpenseCategory;
use App\Modules\Expenses\Models\ExpenseDraft;
use App\Modules\Expenses\Models\ExpenseLine;
use App\Modules\Expenses\Models\ExpenseRequest;
use App\Modules\Expenses\Support\ReceiptLock;
use Tests\Support\LockProbe;

mutates(ReadInvoice::class);

// An invoice read before an expense is kept with it (plan «Por enviar», §3; POST invoices/read): what it says, once it is
// to the company and free, keeping nothing.

beforeEach(fn () => draftsCompany());

afterEach(fn () => LockProbe::release());

function readInvoice(string $xml): InvoiceReading
{
    return resolve(ReadInvoice::class)->handle($xml, test()->ana->id);
}

it('says who issued it, when, for how much and the category it falls in, keeping nothing', function (): void {
    $reading = readInvoice(expenseInvoice());

    expect($reading)->toEqual(new InvoiceReading('HOTEL DE PRUEBA', 'AAA010101AAA', $reading->issuedOn, 10_403_20, $this->hotel->id))
        ->and($reading->issuedOn->toDateString())->toBe('2026-11-20')
        ->and(ExpenseDraft::query()->count())->toBe(0)
        ->and(draftsRoomTaken())->toBe(0);
});

it('says no category when none of the company is the one it falls in', function (): void {
    // Two categories know no SAT key: neither is the one it falls in.
    ExpenseCategory::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'Otros']);
    $this->hotel->forceFill(['archived_at' => now()])->save();

    expect(readInvoice(expenseInvoice())->categoryId)->toBeNull();
});

it('refuses an invoice it cannot read, or one to another company', function (array $replace, string $refusal): void {
    expect(draftsRefusal(fn () => readInvoice(expenseInvoice($replace))))->toBe($refusal);
})->with([
    'not a CFDI' => [['<cfdi:Comprobante' => '<Factura'], 'invoice_unreadable'],
    'to another company' => [['XAXX010101000' => 'BBB010101BBB'], 'invoice_other_company'],
]);

it('refuses an invoice the company already holds, saying where without saying whose', function (Closure $holds, string $refusal): void {
    $holds();

    expect(draftsRefusal(fn () => readInvoice(expenseInvoice())))->toBe($refusal);
})->with([
    'in a line' => [fn () => ExpenseLine::factory()->invoiced('5F8E2A1C-3B4D-4E6F-9A7B-1C2D3E4F5A6B')->create(['tenant_id' => test()->tenant->id, 'request_id' => ExpenseRequest::factory()->reimbursement()->create(['tenant_id' => test()->tenant->id])->id, 'category_id' => test()->taxi->id]), 'invoice_used'],
    'in an expense she keeps' => [fn () => ExpenseDraft::factory()->invoiced('5f8e2a1c-3b4d-4e6f-9a7b-1c2d3e4f5a6b')->create(['tenant_id' => test()->tenant->id, 'employee_id' => test()->ana->id, 'category_id' => test()->taxi->id]), 'invoice_pending'],
    'in an expense someone else keeps' => [fn () => ExpenseDraft::factory()->invoiced('5f8e2a1c-3b4d-4e6f-9a7b-1c2d3e4f5a6b')->create(['tenant_id' => test()->tenant->id, 'category_id' => test()->taxi->id]), 'invoice_held'],
]);

it('never waits for whoever is keeping the same invoice', function (): void {
    LockProbe::hold(ReceiptLock::TAKE, ReceiptLock::keysInOrder($this->tenant->id, ['5F8E2A1C-3B4D-4E6F-9A7B-1C2D3E4F5A6B']));

    expect(readInvoice(expenseInvoice())->totalCents)->toBe(10_403_20);
});
