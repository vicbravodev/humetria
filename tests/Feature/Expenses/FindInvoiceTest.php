<?php

declare(strict_types=1);

use App\Models\AuditEntry;
use App\Modules\Expenses\Actions\FindInvoice;
use App\Modules\Expenses\Enums\RequestStatus;
use App\Modules\Expenses\Models\ExpenseCategory;
use App\Modules\Expenses\Models\ExpenseDraft;
use App\Modules\Expenses\Models\ExpenseLine;
use App\Modules\Expenses\Models\ExpenseRequest;
use App\Modules\Organization\Models\Employee;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Support\Facades\Log;

mutates(FindInvoice::class);

// Accounting looks an invoice up by its folio (C-08): in which request and which of its receipts, in whose «Por enviar» and
// since when, or that nobody has it; never the amount, the issuer nor anything of the expense. The lookup is audited with
// the last four characters of the folio and what was found, never whose it is (C-28).

const LOOKED_UP_FOLIO = '5F8E2A1C-3B4D-4E6F-9A7B-1C2D3E4F5A6B';

beforeEach(function (): void {
    $this->tenant = Tenant::factory()->create();
    workIn($this->tenant);
    $this->travelTo('2026-11-05 18:00:00');
    $this->ana = Employee::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'Ana Solís']);
    $this->taxi = ExpenseCategory::factory()->create(['tenant_id' => $this->tenant->id]);
    $this->request = ExpenseRequest::factory()->reimbursement()->status(RequestStatus::InReview)->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id]);
    $this->in = ['tenant_id' => $this->tenant->id, 'request_id' => $this->request->id, 'category_id' => $this->taxi->id];
});

it('tells in which request an invoice is, who asked for it, and which of its receipts it is, as the review counts them', function (): void {
    // The review counts what was spent in the order the lines came, a voided or rejected one too, never an estimate.
    ExpenseLine::factory()->create([...$this->in, 'created_at' => '2026-11-01 12:00:00']);
    ExpenseLine::factory()->actual()->create([...$this->in, 'created_at' => '2026-11-02 12:00:00', 'voided_at' => '2026-11-03 12:00:00']);
    ExpenseLine::factory()->actual()->create([...$this->in, 'id' => '00000000-0000-4000-8000-000000000001', 'created_at' => '2026-11-04 12:00:00']);
    ExpenseLine::factory()->invoiced('5f8e2a1c-3b4d-4e6f-9a7b-1c2d3e4f5a6b')->create([...$this->in, 'id' => '00000000-0000-4000-8000-000000000002', 'created_at' => '2026-11-04 12:00:00']);
    ExpenseLine::factory()->actual()->create([...$this->in, 'id' => '00000000-0000-4000-8000-000000000000', 'created_at' => '2026-11-04 13:00:00']);

    expect(resolve(FindInvoice::class)->handle(LOOKED_UP_FOLIO))->toBe([
        'found' => 'request',
        'requestId' => $this->request->id,
        'name' => 'Ana Solís',
        'kindLabel' => 'Reembolso',
        'statusLabel' => 'En revisión',
        'line' => 3,
    ]);

    $entry = AuditEntry::query()->sole();
    expect($entry->only(['tenant_id', 'event', 'subject_type', 'subject_id', 'metadata']))->toEqual([
        'tenant_id' => $this->tenant->id,
        'event' => 'expenses.invoice_looked_up',
        'subject_type' => $this->request->getMorphClass(),
        'subject_id' => $this->request->id,
        'metadata' => ['folio_ending' => '5A6B', 'found' => 'request'],
    ]);
});

it('reads where an advance stands as the panel does, «Vencido» when it is overdue', function (): void {
    $advance = ExpenseRequest::factory()->status(RequestStatus::Released)->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'overdue_at' => '2026-11-04 18:00:00']);
    ExpenseLine::factory()->invoiced(LOOKED_UP_FOLIO)->create([...$this->in, 'request_id' => $advance->id]);

    expect(resolve(FindInvoice::class)->handle(LOOKED_UP_FOLIO))->toMatchArray(['requestId' => $advance->id, 'kindLabel' => 'Anticipo', 'statusLabel' => 'Vencido', 'line' => 1]);
});

it('tells in whose «Por enviar» an invoice is and since which day in Mexico City, and nothing else of the expense', function (): void {
    // 03:00 UTC of the 4th is still the 3rd in Mexico City.
    ExpenseDraft::factory()->invoiced(LOOKED_UP_FOLIO)->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'category_id' => $this->taxi->id, 'created_at' => '2026-11-04 03:00:00']);

    expect(resolve(FindInvoice::class)->handle(LOOKED_UP_FOLIO))->toBe(['found' => 'draft', 'name' => 'Ana Solís', 'since' => '2026-11-03']);

    expect(AuditEntry::query()->sole()->only(['tenant_id', 'event', 'subject_type', 'subject_id', 'metadata']))->toEqual([
        'tenant_id' => $this->tenant->id,
        'event' => 'expenses.invoice_looked_up',
        'subject_type' => null,
        'subject_id' => null,
        'metadata' => ['folio_ending' => '5A6B', 'found' => 'draft'],
    ]);
});

it('says nobody has an invoice in a request before that someone keeps it, as the rule that refuses it', function (): void {
    ExpenseDraft::factory()->invoiced(LOOKED_UP_FOLIO)->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'category_id' => $this->taxi->id]);
    ExpenseLine::factory()->invoiced(LOOKED_UP_FOLIO)->create($this->in);

    expect(resolve(FindInvoice::class)->handle(LOOKED_UP_FOLIO)['found'])->toBe('request');
});

it('says nobody has an invoice nobody holds, a voided line\'s or another company\'s, and the same words for each', function (Closure $holder): void {
    $holder();

    expect(resolve(FindInvoice::class)->handle(LOOKED_UP_FOLIO))->toBe(['found' => 'none']);

    expect(AuditEntry::query()->sole()->only(['tenant_id', 'event', 'subject_type', 'subject_id', 'metadata']))->toEqual([
        'tenant_id' => $this->tenant->id,
        'event' => 'expenses.invoice_looked_up',
        'subject_type' => null,
        'subject_id' => null,
        'metadata' => ['folio_ending' => '5A6B', 'found' => 'none'],
    ]);
})->with([
    'nobody' => [fn () => null],
    'a voided line' => [fn () => ExpenseLine::factory()->invoiced(LOOKED_UP_FOLIO)->create([...test()->in, 'voided_at' => '2026-11-03 12:00:00'])],
    'a line of another company' => [fn () => ExpenseLine::factory()->invoiced(LOOKED_UP_FOLIO)->create()],
    'an expense another company keeps' => [fn () => ExpenseDraft::factory()->invoiced(LOOKED_UP_FOLIO)->create()],
]);

it('logs the lookup with the last four characters of the folio and what was found, never whose it is', function (): void {
    Log::spy();
    ExpenseDraft::factory()->invoiced(LOOKED_UP_FOLIO)->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'category_id' => $this->taxi->id]);

    resolve(FindInvoice::class)->handle(LOOKED_UP_FOLIO);

    Log::shouldHaveReceived('info')->once()->with('expenses.invoice_looked_up', ['folio_ending' => '5A6B', 'found' => 'draft']);
});

it('reads a folio as typed: trimmed, in capitals and without spaces inside', function (string $typed, ?string $uuid): void {
    expect(FindInvoice::uuidOf($typed))->toBe($uuid);
})->with([
    'as the SAT writes it' => [LOOKED_UP_FOLIO, LOOKED_UP_FOLIO],
    'in small letters, with spaces around' => ["  5f8e2a1c-3b4d-4e6f-9a7b-1c2d3e4f5a6b\t", LOOKED_UP_FOLIO],
    'with spaces inside, as copied from a PDF' => ['5F8E2A1C-3B4D-4E6F- 9A7B -1C2D3E4F5A6B', LOOKED_UP_FOLIO],
    'without its dashes' => ['5F8E2A1C3B4D4E6F9A7B1C2D3E4F5A6B', null],
    'one character short' => ['5F8E2A1C-3B4D-4E6F-9A7B-1C2D3E4F5A6', null],
    'one character long' => ['5F8E2A1C-3B4D-4E6F-9A7B-1C2D3E4F5A6BC', null],
    'a letter that is not hexadecimal' => ['5F8E2A1C-3B4D-4E6F-9A7B-1C2D3E4F5A6G', null],
    'empty' => ['', null],
    'the series and folio of the invoice' => ['A-1234', null],
]);
