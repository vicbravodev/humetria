<?php

declare(strict_types=1);

use App\Modules\Expenses\Enums\ApprovalDecision;
use App\Modules\Expenses\Enums\LineStatus;
use App\Modules\Expenses\Enums\RequestStatus;
use App\Modules\Expenses\Enums\ReversalKind;
use App\Modules\Expenses\Models\ExpenseApproval;
use App\Modules\Expenses\Models\ExpenseLine;
use App\Modules\Expenses\Models\ExpenseRequest;
use App\Modules\Expenses\Models\ExpenseReversal;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

// Each decision accounting undid (C-29), with why, who and when: the database keeps it whole, a receipt with its line and
// what it was, a release or a rejection with the approval it undid, once, and always a reason of 5 to 500 characters.

beforeEach(function (): void {
    workIn($this->tenant = Tenant::factory()->create());
    $this->request = ExpenseRequest::factory()->status(RequestStatus::InReview)->create(['tenant_id' => $this->tenant->id]);
    $this->line = ExpenseLine::factory()->create(['tenant_id' => $this->tenant->id, 'request_id' => $this->request->id]);
    $this->approval = ExpenseApproval::factory()->create(['tenant_id' => $this->tenant->id, 'request_id' => $this->request->id, 'level' => null, 'approver_employee_id' => null, 'decided_by_employee_id' => null, 'decided_by_user_id' => accountantOf($this->tenant)->id, 'decision' => ApprovalDecision::Approved]);
    $this->in = ['tenant_id' => $this->tenant->id, 'request_id' => $this->request->id];
});

it('keeps a payment undone, with when it was decided, who undid it, when and why', function (): void {
    $reversal = ExpenseReversal::factory()->create(ExpenseReversal::factory()->raw($this->in))->fresh();

    expect($reversal?->only(['kind', 'line_id', 'line_status', 'approval_id', 'reason']))
        ->toBe(['kind' => ReversalKind::Payment, 'line_id' => null, 'line_status' => null, 'approval_id' => null, 'reason' => 'Se marcó pagada antes de la transferencia.'])
        ->and($reversal?->decided_at->toIso8601String())->toBe('2026-11-20T18:00:00+00:00')
        ->and($reversal?->undone_at->toIso8601String())->toBe('2026-11-23T17:00:00+00:00');
});

it('keeps a receipt undone with its line and what it was', function (): void {
    $reversal = ExpenseReversal::factory()->create([...$this->in, 'kind' => ReversalKind::Receipt, 'line_id' => $this->line->id, 'line_status' => LineStatus::Rejected])->fresh();

    expect($reversal?->only(['kind', 'line_id', 'line_status']))->toBe(['kind' => ReversalKind::Receipt, 'line_id' => $this->line->id, 'line_status' => LineStatus::Rejected]);
});

it('refuses a reversal the database cannot keep whole', function (Closure $attributes, string $constraint): void {
    expect(fn () => DB::transaction(fn () => ExpenseReversal::factory()->create([...$this->in, ...$attributes($this)])))->toThrow(QueryException::class, $constraint);
})->with([
    'a receipt without its line' => [fn (): array => ['kind' => ReversalKind::Receipt], 'expense_reversals_receipt_names_its_line'],
    'a payment with a line' => [fn ($test): array => ['line_id' => $test->line->id, 'line_status' => LineStatus::Accepted], 'expense_reversals_receipt_names_its_line'],
    'a receipt without what it was' => [fn ($test): array => ['kind' => ReversalKind::Receipt, 'line_id' => $test->line->id], 'expense_reversals_receipt_names_its_line'],
    'a receipt that was not decided' => [fn ($test): array => ['kind' => ReversalKind::Receipt, 'line_id' => $test->line->id, 'line_status' => LineStatus::Pending], 'expense_reversals_line_was_decided'],
    'a release without its approval' => [fn (): array => ['kind' => ReversalKind::Release], 'expense_reversals_step_names_its_approval'],
    'a rejection without its approval' => [fn (): array => ['kind' => ReversalKind::Rejection], 'expense_reversals_step_names_its_approval'],
    'a payment with an approval' => [fn ($test): array => ['approval_id' => $test->approval->id], 'expense_reversals_step_names_its_approval'],
    'a reason of 4 characters' => [fn (): array => ['reason' => '  abcd  '], 'expense_reversals_reason_length'],
    'a reason past 500 characters' => [fn (): array => ['reason' => str_repeat('a', 501)], 'expense_reversals_reason_length'],
    'no reason' => [fn (): array => ['reason' => null], 'reason'],
    'nobody who undid it' => [fn (): array => ['undone_by_user_id' => null], 'undone_by_user_id'],
]);

it('refuses a decision it does not know', function (): void {
    $reversal = ExpenseReversal::factory()->create($this->in);

    expect(fn () => DB::table('expense_reversals')->where('id', $reversal->id)->update(['kind' => 'forgiven']))->toThrow(QueryException::class, 'expense_reversals_kind_known');
});

it('takes a reason of 5 and of 500 characters', function (string $reason): void {
    expect(ExpenseReversal::factory()->create([...$this->in, 'reason' => $reason])->exists)->toBeTrue();
})->with([str_repeat('a', 5), str_repeat('a', 500)]);

it('undoes an approval of accounting once', function (): void {
    ExpenseReversal::factory()->create([...$this->in, 'kind' => ReversalKind::Release, 'approval_id' => $this->approval->id]);

    expect(fn () => ExpenseReversal::factory()->create([...$this->in, 'kind' => ReversalKind::Release, 'approval_id' => $this->approval->id]))->toThrow(QueryException::class, 'expense_reversals_approval_once');
});
