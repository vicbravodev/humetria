<?php

declare(strict_types=1);

use App\Modules\Expenses\Actions\MoveDraftToAdvance;
use App\Modules\Expenses\Actions\SubmitProof;
use App\Modules\Expenses\Enums\LinePhase;
use App\Modules\Expenses\Enums\PaidWith;
use App\Modules\Expenses\Enums\RequestStatus;
use App\Modules\Expenses\Enums\SatStatus;
use App\Modules\Expenses\Exceptions\DraftsRefused;
use App\Modules\Expenses\Jobs\VerifyCfdi;
use App\Modules\Expenses\Models\ExpenseCenter;
use App\Modules\Expenses\Models\ExpenseDraft;
use App\Modules\Expenses\Models\ExpenseLine;
use App\Modules\Expenses\Models\ExpensePolicy;
use App\Modules\Expenses\Models\ExpensePolicyCap;
use App\Modules\Expenses\Models\ExpenseRequest;
use App\Modules\Expenses\Support\PersonLock;
use App\Modules\Expenses\Support\ReceiptLock;
use App\Modules\Expenses\Support\RequestLock;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Tests\Support\LockProbe;

mutates(MoveDraftToAdvance::class);

// An expense the person kept, moved to their advance whose money was given (plan «Por enviar», §3 and §8): a line of what was
// really spent under the same id, with the same files and invoice; the expense goes.

beforeEach(function (): void {
    draftsCompany();
    Queue::fake();
    $this->advance = ExpenseRequest::factory()->status(RequestStatus::Released)->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id]);
    $this->draft = ExpenseDraft::factory()->ticket(str_repeat('a', 64))->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'category_id' => $this->taxi->id, 'description' => 'Del aeropuerto', 'pdf_path' => 'receipts/ticket.pdf']);
});

afterEach(fn () => LockProbe::release());

function moveToAdvance(?PaidWith $paidWith = null, ?string $overrunReason = null, ?string $draftId = null, ?string $requestId = null): ExpenseLine
{
    return resolve(MoveDraftToAdvance::class)->handle($draftId ?? test()->draft->id, test()->ana->id, $requestId ?? test()->advance->id, $paidWith, $overrunReason);
}

it('makes it a line of what was spent of the advance under its id, with its files, paid with her own money', function (): void {
    $line = moveToAdvance()->fresh();

    expect([...$line?->only(['id', 'request_id', 'phase', 'paid_with', 'category_id', 'amount_cents', 'description', 'overrun_reason', 'exceeds_policy', 'deductible', 'cfdi_uuid', 'receipt_sha256', 'xml_path', 'pdf_path', 'photo_path', 'sat_status']) ?? [], 'spent_on' => $line?->spent_on?->toDateString()])->toBe([
        'id' => $this->draft->id,
        'request_id' => $this->advance->id,
        'phase' => LinePhase::Actual,
        'paid_with' => PaidWith::Own,
        'category_id' => $this->taxi->id,
        'amount_cents' => 350_00,
        'description' => 'Del aeropuerto',
        'overrun_reason' => null,
        'exceeds_policy' => false,
        'deductible' => false,
        'cfdi_uuid' => null,
        'receipt_sha256' => str_repeat('a', 64),
        'xml_path' => null,
        'pdf_path' => 'receipts/ticket.pdf',
        'photo_path' => 'receipts/ticket.jpg',
        'sat_status' => null,
        'spent_on' => '2026-11-10',
    ])->and(ExpenseDraft::query()->whereKey($this->draft->id)->exists())->toBeFalse();
});

it('keeps how it was paid when it is said', function (): void {
    expect(moveToAdvance(PaidWith::CompanyWallet)->fresh()?->paid_with)->toBe(PaidWith::CompanyWallet);
});

it('moves its invoice with what it says, and asks the SAT once it moved, only where it is switched on', function (bool $enabled): void {
    config(['expenses.sat_enabled' => $enabled]);
    $draft = ExpenseDraft::factory()->invoiced('5f8e2a1c-3b4d-4e6f-9a7b-1c2d3e4f5a6b')->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'category_id' => $this->hotel->id, 'issuer_name' => 'HOTEL DE PRUEBA', 'cfdi' => ['taxes' => []]]);

    $line = moveToAdvance(draftId: $draft->id)->fresh();

    expect($line?->only(['deductible', 'cfdi_uuid', 'issuer_rfc', 'issuer_name', 'receiver_rfc', 'cfdi_total_cents', 'cfdi', 'xml_path', 'sat_status']))->toBe([
        'deductible' => true,
        'cfdi_uuid' => '5f8e2a1c-3b4d-4e6f-9a7b-1c2d3e4f5a6b',
        'issuer_rfc' => 'AAA010101AAA',
        'issuer_name' => 'HOTEL DE PRUEBA',
        'receiver_rfc' => 'XAXX010101000',
        'cfdi_total_cents' => 10_403_20,
        'cfdi' => ['taxes' => []],
        'xml_path' => 'receipts/invoice.xml',
        'sat_status' => $enabled ? SatStatus::Pending : null,
    ])->and(Queue::pushed(VerifyCfdi::class)->map(fn (VerifyCfdi $job): array => [$job->tenantId, $job->lineId])->all())->toBe($enabled ? [[$this->tenant->id, $draft->id]] : []);
})->with(['switched on' => true, 'switched off' => false]);

it('refuses what cannot move, and moves nothing', function (Closure $arrange, string $refusal): void {
    $arrange();

    expect(draftsRefusal(fn () => moveToAdvance()))->toBe($refusal)
        ->and(ExpenseDraft::query()->whereKey($this->draft->id)->exists())->toBeTrue()
        ->and(ExpenseLine::query()->whereKey($this->draft->id)->exists())->toBeFalse();
})->with([
    'Gastos off in her work center' => [fn () => ExpenseCenter::query()->delete(), 'center_disabled'],
    'an advance not given yet' => [fn () => test()->advance->update(['status' => RequestStatus::AwaitingAccounting]), 'line_closed'],
    'an advance already sent to be reviewed' => [fn () => test()->advance->update(['status' => RequestStatus::InReview]), 'line_closed'],
    'a reimbursement' => [fn () => test()->advance = ExpenseRequest::factory()->reimbursement()->status(RequestStatus::InReview)->create(['tenant_id' => test()->tenant->id, 'employee_id' => test()->ana->id]), 'line_closed'],
    'an advance of 20 spent' => [fn () => ExpenseLine::factory()->actual()->count(20)->create(['tenant_id' => test()->tenant->id, 'request_id' => test()->advance->id, 'category_id' => test()->taxi->id]), 'too_many_lines'],
    'a category archived since it was kept' => [fn () => test()->taxi->forceFill(['archived_at' => now()])->save(), 'category_unavailable'],
    'an invoice to the company she no longer works for' => [fn () => test()->draft->forceFill(['receipt_sha256' => null, 'cfdi_uuid' => '5f8e2a1c-3b4d-4e6f-9a7b-1c2d3e4f5a6b', 'issuer_rfc' => 'AAA010101AAA', 'receiver_rfc' => 'BBB010101BBB', 'cfdi_total_cents' => 10_403_20, 'xml_path' => 'receipts/x.xml'])->save(), 'invoice_other_company'],
    'its ticket in a line' => [fn () => ExpenseLine::factory()->actual()->create(['tenant_id' => test()->tenant->id, 'category_id' => test()->taxi->id])->forceFill(['receipt_sha256' => str_repeat('a', 64)])->save(), 'receipt_used'],
    'its invoice in a line' => [function (): void {
        test()->draft->forceFill(['receipt_sha256' => null, 'cfdi_uuid' => '5f8e2a1c-3b4d-4e6f-9a7b-1c2d3e4f5a6b', 'issuer_rfc' => 'AAA010101AAA', 'receiver_rfc' => 'XAXX010101000', 'cfdi_total_cents' => 10_403_20, 'xml_path' => 'receipts/x.xml'])->save();
        ExpenseLine::factory()->invoiced('5f8e2a1c-3b4d-4e6f-9a7b-1c2d3e4f5a6b')->create(['tenant_id' => test()->tenant->id, 'category_id' => test()->taxi->id]);
    }, 'invoice_used'],
]);

it('takes a 20th expense', function (): void {
    ExpenseLine::factory()->actual()->count(19)->create(['tenant_id' => $this->tenant->id, 'request_id' => $this->advance->id, 'category_id' => $this->taxi->id]);
    ExpenseLine::factory()->count(3)->create(['tenant_id' => $this->tenant->id, 'request_id' => $this->advance->id, 'category_id' => $this->taxi->id]);

    expect(moveToAdvance()->id)->toBe($this->draft->id);
});

it('never reaches an expense or an advance that is not hers', function (Closure $ids): void {
    [$draftId, $requestId] = $ids();

    expect(fn () => moveToAdvance(draftId: $draftId, requestId: $requestId))->toThrow(ModelNotFoundException::class)
        ->and(ExpenseDraft::query()->withoutGlobalScopes()->whereKey($draftId)->exists())->toBeTrue();
})->with([
    'a colleague\'s expense' => [fn (): array => [ExpenseDraft::factory()->create(['tenant_id' => test()->tenant->id, 'category_id' => test()->taxi->id])->id, test()->advance->id]],
    'another company\'s expense' => [fn (): array => [ExpenseDraft::factory()->create()->id, test()->advance->id]],
    'a colleague\'s advance' => [fn (): array => [test()->draft->id, ExpenseRequest::factory()->status(RequestStatus::Released)->create(['tenant_id' => test()->tenant->id])->id]],
]);

// P14: why it goes past is asked once the proof is sent, never as an expense moves to the advance, so what the phone kept
// without signal always gets there. The one written now goes over the one it kept.
it('moves what goes past the policy with its receipt without why, keeping the one written now over the one it kept', function (?string $now, ?string $kept, ?string $why): void {
    ExpensePolicy::factory()->create(['tenant_id' => $this->tenant->id, 'no_invoice_cap_cents' => 300_00]);
    $this->draft->forceFill(['overrun_reason' => $kept])->save();

    expect(moveToAdvance(overrunReason: $now)->fresh()?->only(['exceeds_policy', 'overrun_reason']))->toBe(['exceeds_policy' => true, 'overrun_reason' => $why]);
})->with([
    'none' => [null, null, null],
    'blank' => ['  ', null, null],
    'written now' => ['  Era de noche  ', 'Llovía', 'Era de noche'],
    'kept' => [null, '  Llovía ', 'Llovía'],
    'kept, under a blank one' => [' ', 'Llovía', 'Llovía'],
]);

it('sends no proof with what it moved past the policy without why, asking it by its id', function (): void {
    ExpensePolicy::factory()->create(['tenant_id' => $this->tenant->id, 'no_invoice_cap_cents' => 300_00]);
    $line = moveToAdvance();

    expect(fn () => resolve(SubmitProof::class)->handle($this->advance->id, $this->ana->id))
        ->toThrow(fn (DraftsRefused $refused) => expect($refused->refusals)->toBe([['id' => $line->id, 'reason' => 'overrun_reason_missing']]));
});

it('counts what its advance has without invoice, and never holds the company wallet to it', function (?PaidWith $paidWith, bool $exceeds): void {
    ExpensePolicy::factory()->create(['tenant_id' => $this->tenant->id, 'no_invoice_request_cap_cents' => 500_00]);
    ExpenseLine::factory()->actual()->create(['tenant_id' => $this->tenant->id, 'request_id' => $this->advance->id, 'category_id' => $this->taxi->id, 'amount_cents' => 150_01, 'photo_path' => 'receipts/t.jpg']);

    expect(moveToAdvance($paidWith)->exceeds_policy)->toBe($exceeds);
})->with([
    'her own money' => [null, true],
    'the company wallet' => [PaidWith::CompanyWallet, false],
]);

it('counts of its advance without invoice only what was spent up to its day', function (string $day, bool $exceeds): void {
    ExpensePolicy::factory()->create(['tenant_id' => $this->tenant->id, 'no_invoice_request_cap_cents' => 500_00]);
    ExpenseLine::factory()->actual()->create(['tenant_id' => $this->tenant->id, 'request_id' => $this->advance->id, 'category_id' => $this->taxi->id, 'amount_cents' => 150_01, 'photo_path' => 'receipts/t.jpg', 'spent_on' => $day]);

    expect(moveToAdvance()->exceeds_policy)->toBe($exceeds);
})->with([
    'spent the same day' => ['2026-11-10', true],
    'spent the day after' => ['2026-11-11', false],
]);

it('moves an invoice past the cap without invoice, and marks it only by the cap of its category', function (int $amount, bool $exceeds): void {
    $policy = ExpensePolicy::factory()->create(['tenant_id' => $this->tenant->id, 'no_invoice_cap_cents' => 1_00]);
    ExpensePolicyCap::factory()->create(['tenant_id' => $this->tenant->id, 'policy_id' => $policy->id, 'category_id' => $this->hotel->id, 'max_cents' => 5_000_00]);
    $draft = ExpenseDraft::factory()->invoiced('5f8e2a1c-3b4d-4e6f-9a7b-1c2d3e4f5a6b')->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'category_id' => $this->hotel->id, 'amount_cents' => $amount, 'overrun_reason' => 'Era el único']);

    expect(moveToAdvance(draftId: $draft->id)->exceeds_policy)->toBe($exceeds);
})->with([
    'at its cap' => [5_000_00, false],
    'past it' => [5_000_01, true],
]);

it('moves what waits for its receipt without asking why, marked only by the cap of its category (P14)', function (int $amount, bool $exceeds): void {
    $policy = ExpensePolicy::factory()->create(['tenant_id' => $this->tenant->id, 'no_invoice_cap_cents' => 1_00]);
    ExpensePolicyCap::factory()->create(['tenant_id' => $this->tenant->id, 'policy_id' => $policy->id, 'category_id' => $this->taxi->id, 'max_cents' => 300_00]);
    $this->draft->forceFill(['amount_cents' => $amount, 'receipt_sha256' => null, 'pdf_path' => null, 'photo_path' => null])->save();

    expect(moveToAdvance()->only(['exceeds_policy', 'overrun_reason']))->toBe(['exceeds_policy' => $exceeds, 'overrun_reason' => null]);
})->with([
    'at its cap' => [300_00, false],
    'past it' => [300_01, true],
]);

it('logs by ids, never what it says', function (): void {
    Log::spy();

    moveToAdvance(overrunReason: 'Consulta con mi oncólogo');

    Log::shouldHaveReceived('info')->once()->with('expenses.draft_moved', ['draft_id' => $this->draft->id, 'request_id' => $this->advance->id, 'line_id' => $this->draft->id]);
});

it('takes the lock of the person, then of the advance, then of its receipt', function (string $lock, Closure $bindings): void {
    LockProbe::hold($lock, $bindings());

    expect(fn () => moveToAdvance())->toThrow(fn (QueryException $timeout) => expect($timeout->getCode())->toBe('55P03'));
})->with([
    'the person' => [PersonLock::TAKE, fn (): array => [PersonLock::key(test()->ana->id)]],
    'the advance' => [RequestLock::TAKE, fn (): array => [RequestLock::key(test()->advance->id)]],
    'its ticket' => [ReceiptLock::TAKE, fn (): array => ReceiptLock::keysInOrder(test()->tenant->id, [str_repeat('a', 64)])],
]);
