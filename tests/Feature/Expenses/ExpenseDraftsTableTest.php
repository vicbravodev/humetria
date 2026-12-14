<?php

declare(strict_types=1);

use App\Modules\Expenses\Models\ExpenseCategory;
use App\Modules\Expenses\Models\ExpenseDraft;
use App\Modules\Organization\Models\Employee;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// The expenses a person keeps before asking for them (plan «Por enviar», §2): their own table, outside the requests, so no
// board, count or CSV ever sees one. The database keeps them whole: a receipt may wait, never an amount or a day.

beforeEach(function (): void {
    $this->travelTo('2026-11-18 18:00:00');
    workIn($this->tenant = Tenant::factory()->create());
    $this->ana = Employee::factory()->create(['tenant_id' => $this->tenant->id]);
    $this->taxi = ExpenseCategory::factory()->create(['tenant_id' => $this->tenant->id]);
    $this->in = ['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'category_id' => $this->taxi->id];
});

it('keeps an expense still without its receipt, touched by the person when it was kept', function (): void {
    $draft = ExpenseDraft::factory()->create($this->in)->fresh();

    expect($draft?->only(['amount_cents', 'deductible', 'exceeds_policy', 'cfdi_uuid', 'receipt_sha256', 'xml_path', 'pdf_path', 'photo_path', 'prune_warned_at', 'leave_noticed_at']))
        ->toBe(['amount_cents' => 350_00, 'deductible' => false, 'exceeds_policy' => false, 'cfdi_uuid' => null, 'receipt_sha256' => null, 'xml_path' => null, 'pdf_path' => null, 'photo_path' => null, 'prune_warned_at' => null, 'leave_noticed_at' => null])
        ->and($draft?->spent_on?->toDateString())->toBe('2026-11-10')
        ->and($draft?->touched_at->toIso8601String())->toBe(now()->toIso8601String());
});

it('keeps an expense with its invoice, as a line keeps one', function (): void {
    $draft = ExpenseDraft::factory()->invoiced('5F8E2A1C-3B4D-4E6F-9A7B-1C2D3E4F5A6B')->create([...$this->in, 'cfdi' => ['subtotal' => 896_83]])->fresh();

    expect($draft?->only(['cfdi_uuid', 'deductible', 'cfdi_total_cents', 'cfdi']))
        ->toBe(['cfdi_uuid' => '5f8e2a1c-3b4d-4e6f-9a7b-1c2d3e4f5a6b', 'deductible' => true, 'cfdi_total_cents' => 10_403_20, 'cfdi' => ['subtotal' => 896_83]]);
});

it('refuses an expense the database cannot keep whole', function (array $attributes, string $constraint): void {
    expect(fn () => DB::transaction(fn () => ExpenseDraft::factory()->create([...$this->in, ...$attributes])))->toThrow(QueryException::class, $constraint);
})->with([
    'nothing spent' => [['amount_cents' => 0], 'expense_drafts_amount_positive'],
    'above the total of its invoice' => [['cfdi_uuid' => '5f8e2a1c-3b4d-4e6f-9a7b-1c2d3e4f5a6b', 'issuer_rfc' => 'AAA010101AAA', 'receiver_rfc' => 'XAXX010101000', 'cfdi_total_cents' => 100_00, 'xml_path' => 'receipts/invoice.xml', 'amount_cents' => 100_01], 'expense_drafts_within_the_invoice'],
    'an invoice without its XML' => [['cfdi_uuid' => '5f8e2a1c-3b4d-4e6f-9a7b-1c2d3e4f5a6b', 'issuer_rfc' => 'AAA010101AAA', 'receiver_rfc' => 'XAXX010101000', 'cfdi_total_cents' => 10_403_20], 'expense_drafts_cfdi_whole'],
    'what an invoice says without one' => [['cfdi' => ['subtotal' => 1]], 'expense_drafts_cfdi_with_its_invoice'],
    'deductible without an invoice' => [['deductible' => true], 'expense_drafts_deductible_needs_invoice'],
    'an empty reason to go past the policy' => [['overrun_reason' => '   '], 'expense_drafts_overrun_reason_length'],
    'a reason past 500 characters' => [['overrun_reason' => str_repeat('a', 501)], 'expense_drafts_overrun_reason_length'],
    'no day' => [['spent_on' => null], 'spent_on'],
    'never touched' => [['touched_at' => null], 'touched_at'],
]);

it('takes a reason to go past the policy of up to 500 characters', function (): void {
    expect(ExpenseDraft::factory()->create([...$this->in, 'overrun_reason' => str_repeat('a', 500)])->exists)->toBeTrue();
});

it('keeps an invoice or a ticket in one expense of the company at most, and another company\'s apart', function (Closure $held, string $index): void {
    $held()->create($this->in);
    $held()->create();

    expect(fn () => DB::transaction(fn () => $held()->create($this->in)))
        ->toThrow(fn (UniqueConstraintViolationException $violation) => expect($violation->index)->toBe($index));
})->with([
    'an invoice' => [fn () => ExpenseDraft::factory()->invoiced('5f8e2a1c-3b4d-4e6f-9a7b-1c2d3e4f5a6b'), 'expense_drafts_cfdi_once'],
    'a ticket' => [fn () => ExpenseDraft::factory()->ticket(str_repeat('a', 64)), 'expense_drafts_receipt_once'],
]);

it('never keeps the expense of a person or in a category of another company', function (string $column): void {
    $foreign = ExpenseDraft::factory()->create();

    expect(fn () => DB::transaction(fn () => ExpenseDraft::factory()->create([...$this->in, $column => $foreign->{$column}])))->toThrow(QueryException::class, 'foreign key');
})->with(['employee_id', 'category_id']);

it('makes the table, and going back drops it', function (): void {
    $migration = require database_path('migrations/2027_03_08_100000_create_expense_drafts_table.php');

    $migration->down();

    expect(Schema::hasTable('expense_drafts'))->toBeFalse();

    $migration->up();

    expect(Schema::hasColumns('expense_drafts', ['id', 'tenant_id', 'employee_id', 'category_id', 'amount_cents', 'spent_on', 'description', 'overrun_reason', 'exceeds_policy', 'deductible', 'cfdi_uuid', 'issuer_rfc', 'issuer_name', 'receiver_rfc', 'cfdi_total_cents', 'cfdi', 'receipt_sha256', 'xml_path', 'pdf_path', 'photo_path', 'touched_at', 'prune_warned_at', 'leave_noticed_at', 'created_at', 'updated_at']))->toBeTrue();
});
