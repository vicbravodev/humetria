<?php

declare(strict_types=1);

use App\Modules\Expenses\Exceptions\RequestRefused;
use App\Modules\Expenses\Exceptions\UnreadableCfdi;
use App\Modules\Expenses\Models\ExpenseCategory;
use App\Modules\Expenses\Models\ExpenseDraft;
use App\Modules\Expenses\Models\ExpenseLine;
use App\Modules\Expenses\Models\ExpenseRequest;
use App\Modules\Expenses\Support\ReceiptIntake;
use App\Modules\Expenses\Support\ReceiptLock;
use App\Modules\Organization\Models\Employee;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Support\LockProbe;

mutates(ReceiptIntake::class);

afterEach(fn () => LockProbe::release());

// What a receipt is, apart from the line it proves: the invoice read and checked (to the company, not used by another live
// line), the fingerprint of a receipt without invoice, its files kept, and the same ticket never twice.

beforeEach(function (): void {
    config(['filesystems.expense_files' => 'fake-expense_files']);
    Storage::fake('fake-expense_files');
    config(['billing.versions.v2.plans.cumplimiento.quotas.storage_bytes' => 100_000_000]);
    [, $account] = paidCompany();
    $this->tenant = planFor($account);
    workIn($this->tenant);
    // Ana works for XAXX010101000, the receiver of the CFDI of the hotel.
    $this->tenant->forceFill(['rfc' => 'XAXX010101000'])->save();
    $this->ana = Employee::factory()->create(['tenant_id' => $this->tenant->id]);
    $this->taxi = ExpenseCategory::factory()->create(['tenant_id' => $this->tenant->id]);
    $request = ExpenseRequest::factory()->reimbursement()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id]);
    $this->in = ['tenant_id' => $this->tenant->id, 'request_id' => $request->id, 'category_id' => $this->taxi->id];
    $this->line = ExpenseLine::factory()->actual()->create($this->in);
    $this->fixtures = __DIR__.'/../../Fixtures/';
});

function intakeRefusal(Closure $intake): ?string
{
    try {
        $intake();
    } catch (RequestRefused $refused) {
        return $refused->reason;
    }

    return null;
}

it('reads the invoice to the company of the person\'s work center', function (): void {
    $invoice = resolve(ReceiptIntake::class)->invoice((string) file_get_contents(expenseInvoice()), $this->ana->id);

    expect($invoice->uuid)->toBe('5F8E2A1C-3B4D-4E6F-9A7B-1C2D3E4F5A6B')->and($invoice->receiverRfc)->toBe('XAXX010101000');
});

it('refuses what is not an invoice, with why as its previous', function (): void {
    try {
        resolve(ReceiptIntake::class)->invoice('<no-soy-factura/>', $this->ana->id);
        $refused = null;
    } catch (RequestRefused $caught) {
        $refused = $caught;
    }

    expect($refused?->reason)->toBe('invoice_unreadable')->and($refused?->getPrevious())->toBeInstanceOf(UnreadableCfdi::class);
});

it('refuses an invoice to another company, or for a person the company does not have', function (): void {
    $other = (string) file_get_contents(expenseInvoice(['XAXX010101000' => 'BBB010101BBB']));

    expect(intakeRefusal(fn () => resolve(ReceiptIntake::class)->invoice($other, $this->ana->id)))->toBe('invoice_other_company')
        ->and(intakeRefusal(fn () => resolve(ReceiptIntake::class)->invoice((string) file_get_contents(expenseInvoice()), (string) Str::uuid())))->toBe('invoice_other_company');
});

it('refuses an invoice another live line holds, never the line\'s own or a voided one\'s', function (?array $holder, ?string $refusal): void {
    if ($holder !== null) {
        ExpenseLine::factory()->invoiced('5F8E2A1C-3B4D-4E6F-9A7B-1C2D3E4F5A6B')->create([...$this->in, ...$holder]);
    }

    expect(intakeRefusal(fn () => resolve(ReceiptIntake::class)->claimInvoice($this->tenant->id, '5F8E2A1C-3B4D-4E6F-9A7B-1C2D3E4F5A6B', $this->ana->id, [$this->line->id])))->toBe($refusal);
})->with([
    'another line' => [[], 'invoice_used'],
    'a voided line' => [['voided_at' => '2026-11-01 12:00:00'], null],
    'nobody' => [null, null],
]);

it('takes the line\'s own invoice sent again', function (): void {
    $own = ExpenseLine::factory()->invoiced('5F8E2A1C-3B4D-4E6F-9A7B-1C2D3E4F5A6B')->create($this->in);

    expect(intakeRefusal(fn () => resolve(ReceiptIntake::class)->claimInvoice($this->tenant->id, '5F8E2A1C-3B4D-4E6F-9A7B-1C2D3E4F5A6B', $this->ana->id, [$own->id])))->toBeNull();
});

// An expense a person keeps to ask for later holds its invoice for the whole company, as a line does (C-08; plan «Por
// enviar», P1): the person is told it is among their own, or among someone else's without saying whose (P2).

it('refuses an invoice an expense kept to ask for later holds, saying whether it is the person\'s own', function (Closure $holder, ?string $refusal): void {
    $holder();

    expect(intakeRefusal(fn () => resolve(ReceiptIntake::class)->claimInvoice($this->tenant->id, '5F8E2A1C-3B4D-4E6F-9A7B-1C2D3E4F5A6B', $this->ana->id, [$this->line->id])))->toBe($refusal);
})->with([
    'one of the person' => [fn () => ExpenseDraft::factory()->invoiced('5f8e2a1c-3b4d-4e6f-9a7b-1c2d3e4f5a6b')->create(['tenant_id' => test()->tenant->id, 'employee_id' => test()->ana->id, 'category_id' => test()->taxi->id]), 'invoice_pending'],
    'one of someone else' => [fn () => ExpenseDraft::factory()->invoiced('5f8e2a1c-3b4d-4e6f-9a7b-1c2d3e4f5a6b')->create(['tenant_id' => test()->tenant->id, 'category_id' => test()->taxi->id]), 'invoice_held'],
    'one of another company' => [fn () => ExpenseDraft::factory()->invoiced('5f8e2a1c-3b4d-4e6f-9a7b-1c2d3e4f5a6b')->create(), null],
]);

it('says an invoice is in a line before that an expense kept to ask for later holds it', function (): void {
    ExpenseDraft::factory()->invoiced('5f8e2a1c-3b4d-4e6f-9a7b-1c2d3e4f5a6b')->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'category_id' => $this->taxi->id]);
    ExpenseLine::factory()->invoiced('5f8e2a1c-3b4d-4e6f-9a7b-1c2d3e4f5a6b')->create($this->in);

    expect(intakeRefusal(fn () => resolve(ReceiptIntake::class)->claimInvoice($this->tenant->id, '5F8E2A1C-3B4D-4E6F-9A7B-1C2D3E4F5A6B', $this->ana->id, [$this->line->id])))->toBe('invoice_used');
});

it('says an invoice is the person\'s own before that someone else holds it', function (): void {
    ExpenseDraft::factory()->invoiced('5f8e2a1c-3b4d-4e6f-9a7b-1c2d3e4f5a6b')->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'category_id' => $this->taxi->id]);

    expect(intakeRefusal(fn () => resolve(ReceiptIntake::class)->claimInvoice($this->tenant->id, '5F8E2A1C-3B4D-4E6F-9A7B-1C2D3E4F5A6B', $this->ana->id, [])))->toBe('invoice_pending')
        ->and(intakeRefusal(fn () => resolve(ReceiptIntake::class)->claimInvoice($this->tenant->id, '5F8E2A1C-3B4D-4E6F-9A7B-1C2D3E4F5A6B', (string) Str::uuid(), [])))->toBe('invoice_held');
});

// Whoever looks an invoice up (FindInvoice) is told who holds it by the same rule that refuses it: what the person keeping
// none would be refused with.
it('tells who of the company holds an invoice by the same rule that refuses it', function (Closure $holder, ?string $held, ?string $refusal): void {
    $holder();
    $intake = resolve(ReceiptIntake::class);

    expect($intake->invoiceHolder($this->tenant->id, '5F8E2A1C-3B4D-4E6F-9A7B-1C2D3E4F5A6B'))->toBe($held)
        ->and(intakeRefusal(fn () => $intake->checkInvoice($this->tenant->id, '5F8E2A1C-3B4D-4E6F-9A7B-1C2D3E4F5A6B', (string) Str::uuid(), [])))->toBe($refusal);
})->with([
    'a live line' => [fn () => ExpenseLine::factory()->invoiced('5f8e2a1c-3b4d-4e6f-9a7b-1c2d3e4f5a6b')->create(test()->in), 'line', 'invoice_used'],
    'a voided line' => [fn () => ExpenseLine::factory()->invoiced('5f8e2a1c-3b4d-4e6f-9a7b-1c2d3e4f5a6b')->create([...test()->in, 'voided_at' => '2026-11-01 12:00:00']), null, null],
    'an expense someone keeps' => [fn () => ExpenseDraft::factory()->invoiced('5f8e2a1c-3b4d-4e6f-9a7b-1c2d3e4f5a6b')->create(['tenant_id' => test()->tenant->id, 'employee_id' => test()->ana->id, 'category_id' => test()->taxi->id]), 'other', 'invoice_held'],
    'a line before an expense kept' => [function (): void {
        ExpenseDraft::factory()->invoiced('5f8e2a1c-3b4d-4e6f-9a7b-1c2d3e4f5a6b')->create(['tenant_id' => test()->tenant->id, 'employee_id' => test()->ana->id, 'category_id' => test()->taxi->id]);
        ExpenseLine::factory()->invoiced('5f8e2a1c-3b4d-4e6f-9a7b-1c2d3e4f5a6b')->create(test()->in);
    }, 'line', 'invoice_used'],
    'another company' => [fn () => ExpenseDraft::factory()->invoiced('5f8e2a1c-3b4d-4e6f-9a7b-1c2d3e4f5a6b')->create(), null, null],
    'nobody' => [fn () => null, null, null],
]);

it('spares every expense it is given, in a line or kept to ask for later: the one being changed or moved', function (): void {
    $draft = ExpenseDraft::factory()->invoiced('5f8e2a1c-3b4d-4e6f-9a7b-1c2d3e4f5a6b')->ticket(str_repeat('a', 64))->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'category_id' => $this->taxi->id]);
    $line = ExpenseLine::factory()->invoiced('5f8e2a1c-3b4d-4e6f-9a7b-1c2d3e4f5a6b')->create([...$this->in, 'receipt_sha256' => str_repeat('a', 64)]);
    $intake = resolve(ReceiptIntake::class);

    expect(intakeRefusal(fn () => $intake->claimInvoice($this->tenant->id, '5F8E2A1C-3B4D-4E6F-9A7B-1C2D3E4F5A6B', $this->ana->id, [$line->id, $draft->id])))->toBeNull()
        ->and(intakeRefusal(fn () => $intake->claimReceipt($this->tenant->id, str_repeat('a', 64), [$draft->id, $line->id])))->toBeNull()
        ->and(intakeRefusal(fn () => $intake->claimInvoice($this->tenant->id, '5F8E2A1C-3B4D-4E6F-9A7B-1C2D3E4F5A6B', $this->ana->id, [$draft->id])))->toBe('invoice_used')
        ->and(intakeRefusal(fn () => $intake->claimInvoice($this->tenant->id, '5F8E2A1C-3B4D-4E6F-9A7B-1C2D3E4F5A6B', $this->ana->id, [$line->id])))->toBe('invoice_pending');
});

it('refuses the same ticket an expense kept to ask for later holds, the person\'s own or not, never another company\'s', function (Closure $holder, ?string $refusal): void {
    $holder();

    expect(intakeRefusal(fn () => resolve(ReceiptIntake::class)->claimReceipt($this->tenant->id, str_repeat('a', 64), [$this->line->id])))->toBe($refusal);
})->with([
    'one of the person' => [fn () => ExpenseDraft::factory()->ticket(str_repeat('a', 64))->create(['tenant_id' => test()->tenant->id, 'employee_id' => test()->ana->id, 'category_id' => test()->taxi->id]), 'receipt_used'],
    'one of someone else' => [fn () => ExpenseDraft::factory()->ticket(str_repeat('a', 64))->create(['tenant_id' => test()->tenant->id, 'category_id' => test()->taxi->id]), 'receipt_used'],
    'one of another company' => [fn () => ExpenseDraft::factory()->ticket(str_repeat('a', 64))->create(), null],
]);

it('looks in the company it is told, whichever the current one is', function (): void {
    ExpenseLine::factory()->invoiced('5f8e2a1c-3b4d-4e6f-9a7b-1c2d3e4f5a6b')->create([...$this->in, 'receipt_sha256' => str_repeat('a', 64)]);
    workIn(Tenant::factory()->create());

    expect(intakeRefusal(fn () => resolve(ReceiptIntake::class)->claimInvoice($this->tenant->id, '5F8E2A1C-3B4D-4E6F-9A7B-1C2D3E4F5A6B', $this->ana->id, [])))->toBe('invoice_used')
        ->and(intakeRefusal(fn () => resolve(ReceiptIntake::class)->claimReceipt($this->tenant->id, str_repeat('a', 64), [])))->toBe('receipt_used');
});

it('asks the lines and the expenses kept to ask for later in one statement, so it never sees one between two moments', function (): void {
    DB::enableQueryLog();

    resolve(ReceiptIntake::class)->claimInvoice($this->tenant->id, '5F8E2A1C-3B4D-4E6F-9A7B-1C2D3E4F5A6B', $this->ana->id, []);
    resolve(ReceiptIntake::class)->claimReceipt($this->tenant->id, str_repeat('a', 64), []);

    $checks = array_values(array_filter(array_column(DB::getQueryLog(), 'query'), fn (string $query): bool => ! str_contains($query, 'pg_advisory_xact_lock')));
    expect($checks)->toHaveCount(2);

    foreach ($checks as $check) {
        expect($check)->toContain('expense_lines')->toContain('expense_drafts');
    }
});

it('fingerprints the photo over the PDF, and nothing with an invoice or without a file', function (): void {
    $intake = resolve(ReceiptIntake::class);
    $invoice = $intake->invoice((string) file_get_contents(expenseInvoice()), $this->ana->id);

    expect($intake->fingerprint(null, $this->fixtures.'policy.pdf', $this->fixtures.'photo.jpg'))->toBe(hash_file('sha256', $this->fixtures.'photo.jpg'))
        ->and($intake->fingerprint(null, $this->fixtures.'policy.pdf', null))->toBe(hash_file('sha256', $this->fixtures.'policy.pdf'))
        ->and($intake->fingerprint($invoice, $this->fixtures.'policy.pdf', null))->toBeNull()
        ->and($intake->fingerprint(null, null, null))->toBeNull();
});

it('keeps each file it is given under the company, and says where, every one as it goes', function (): void {
    $stored = [];

    $paths = resolve(ReceiptIntake::class)->store($this->tenant->id, 'xml-bytes', $this->fixtures.'policy.pdf', $this->fixtures.'photo.png', $stored);

    expect($paths['xml'])->toMatch("#^receipts/{$this->tenant->id}/[0-9a-f-]{36}\\.xml$#")
        ->and($paths['pdf'])->toEndWith('.pdf')
        ->and($paths['photo'])->toEndWith('.png')
        ->and($stored)->toBe([$paths['xml'], $paths['pdf'], $paths['photo']])
        ->and(Storage::disk('fake-expense_files')->get($paths['xml'] ?? ''))->toBe('xml-bytes');
});

it('keeps nothing it is not given', function (): void {
    $stored = [];

    expect(resolve(ReceiptIntake::class)->store($this->tenant->id, null, null, null, $stored))->toBe(['xml' => null, 'pdf' => null, 'photo' => null])
        ->and($stored)->toBe([])
        ->and(Storage::disk('fake-expense_files')->allFiles())->toBe([]);
});

it('refuses the same ticket another live line holds, never the line\'s own or a voided one\'s', function (?array $holder, ?string $refusal): void {
    if ($holder !== null) {
        ExpenseLine::factory()->actual()->create([...$this->in, 'receipt_sha256' => str_repeat('a', 64), ...$holder]);
    }

    expect(intakeRefusal(fn () => resolve(ReceiptIntake::class)->claimReceipt($this->tenant->id, str_repeat('a', 64), [$this->line->id])))->toBe($refusal);
})->with([
    'another line' => [[], 'receipt_used'],
    'a voided line' => [['voided_at' => '2026-11-01 12:00:00'], null],
    'nobody' => [null, null],
]);

it('takes the line\'s own ticket sent again', function (): void {
    $this->line->forceFill(['receipt_sha256' => str_repeat('a', 64)])->save();

    expect(intakeRefusal(fn () => resolve(ReceiptIntake::class)->claimReceipt($this->tenant->id, str_repeat('a', 64), [$this->line->id])))->toBeNull();
});

// Whoever checks that nobody holds a receipt takes its lock first (plan «Por enviar», §4): with another session holding it
// (the probe), the claim waits, even when someone already holds the receipt and the check alone would refuse it.

it('takes the lock of the invoice or the ticket before it checks who holds it', function (Closure $held, string $receipt, Closure $claim): void {
    $held();
    LockProbe::hold(ReceiptLock::TAKE, [ReceiptLock::keysInOrder($this->tenant->id, [$receipt])[0]]);

    expect(fn () => DB::transaction(fn () => $claim()))->toThrow(fn (QueryException $timeout) => expect($timeout->getCode())->toBe('55P03'));
})->with([
    'an invoice' => [
        fn () => ExpenseLine::factory()->invoiced('5F8E2A1C-3B4D-4E6F-9A7B-1C2D3E4F5A6B')->create(test()->in),
        '5f8e2a1c-3b4d-4e6f-9a7b-1c2d3e4f5a6b',
        fn () => resolve(ReceiptIntake::class)->claimInvoice(test()->tenant->id, '5F8E2A1C-3B4D-4E6F-9A7B-1C2D3E4F5A6B', test()->ana->id, [test()->line->id]),
    ],
    'a ticket' => [
        fn () => ExpenseLine::factory()->actual()->create([...test()->in, 'receipt_sha256' => str_repeat('a', 64)]),
        str_repeat('a', 64),
        fn () => resolve(ReceiptIntake::class)->claimReceipt(test()->tenant->id, str_repeat('a', 64), [test()->line->id]),
    ],
]);
