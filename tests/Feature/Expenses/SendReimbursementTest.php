<?php

declare(strict_types=1);

use App\Modules\Expenses\Actions\SendReimbursement;
use App\Modules\Expenses\Data\DraftsToSend;
use App\Modules\Expenses\Enums\LinePhase;
use App\Modules\Expenses\Enums\PaidWith;
use App\Modules\Expenses\Enums\RequestKind;
use App\Modules\Expenses\Enums\RequestStatus;
use App\Modules\Expenses\Enums\SatStatus;
use App\Modules\Expenses\Exceptions\DraftsRefused;
use App\Modules\Expenses\Jobs\VerifyCfdi;
use App\Modules\Expenses\Models\ExpenseCategory;
use App\Modules\Expenses\Models\ExpenseCenter;
use App\Modules\Expenses\Models\ExpenseDraft;
use App\Modules\Expenses\Models\ExpenseLine;
use App\Modules\Expenses\Models\ExpensePolicy;
use App\Modules\Expenses\Models\ExpensePolicyCap;
use App\Modules\Expenses\Models\ExpenseProject;
use App\Modules\Expenses\Models\ExpenseRequest;
use App\Modules\Expenses\Support\PersonLock;
use App\Modules\Expenses\Support\ReceiptLock;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\Support\LockProbe;

mutates(SendReimbursement::class);

// The person asks to be reimbursed for expenses they kept (plan «Por enviar», §3): one request, each line under the id of
// its expense, every expense checked again as it is sent and every one refused at once.

beforeEach(function (): void {
    draftsCompany();
    Queue::fake();
});

afterEach(fn () => LockProbe::release());

/** An expense Ana keeps with the photo of a ticket of its own, a taxi of $350 spent on 10 November, unless told otherwise. */
function keptTicket(array $attributes = []): ExpenseDraft
{
    return ExpenseDraft::factory()->ticket(hash('sha256', (string) Str::uuid()))->create(['tenant_id' => test()->tenant->id, 'employee_id' => test()->ana->id, 'category_id' => test()->taxi->id, ...$attributes]);
}

/** An expense Ana keeps with the CFDI of the hotel to the company. */
function keptInvoice(array $attributes = []): ExpenseDraft
{
    return ExpenseDraft::factory()->invoiced('5f8e2a1c-3b4d-4e6f-9a7b-1c2d3e4f5a6b')->create(['tenant_id' => test()->tenant->id, 'employee_id' => test()->ana->id, 'category_id' => test()->hotel->id, 'amount_cents' => 10_403_20, ...$attributes]);
}

/** @param  list<string>  $ids */
function sendKept(array $ids, array $overrunReasons = [], ?string $projectId = null): ExpenseRequest
{
    return resolve(SendReimbursement::class)->handle(new DraftsToSend(test()->ana->id, $ids, '  Visita a Monterrey  ', $projectId, $overrunReasons));
}

/** @return list<array{id: string, reason: string}>|null */
function sendRefusals(Closure $send): ?array
{
    try {
        $send();
    } catch (DraftsRefused $refused) {
        return $refused->refusals;
    }

    return null;
}

it('asks for the expenses in one reimbursement, from the oldest day to the newest, each line under the id of its expense', function (): void {
    $taxi = keptTicket(['spent_on' => '2026-11-12', 'description' => 'Del aeropuerto', 'pdf_path' => 'receipts/ticket.pdf']);
    $hotel = keptInvoice(['spent_on' => '2026-11-03', 'cfdi' => ['taxes' => []], 'issuer_name' => 'HOTEL DE PRUEBA', 'pdf_path' => 'receipts/invoice.pdf']);

    $request = sendKept([$taxi->id, $hotel->id])->fresh();

    expect($request?->only(['employee_id', 'kind', 'status', 'reason', 'project_id', 'amount_cents']))->toBe([
        'employee_id' => $this->ana->id,
        'kind' => RequestKind::Reimbursement,
        'status' => RequestStatus::InReview,
        'reason' => 'Visita a Monterrey',
        'project_id' => null,
        'amount_cents' => 10_753_20,
    ])
        ->and([$request?->starts_on->toDateString(), $request?->ends_on->toDateString()])->toBe(['2026-11-03', '2026-11-12'])
        ->and(ExpenseDraft::query()->count())->toBe(0)
        ->and(ExpenseLine::query()->where('request_id', $request?->id)->orderBy('spent_on')->get()->map(fn (ExpenseLine $line): array => [...$line->only(['id', 'phase', 'paid_with', 'category_id', 'amount_cents', 'description', 'deductible', 'cfdi_uuid', 'receipt_sha256', 'issuer_rfc', 'issuer_name', 'receiver_rfc', 'cfdi_total_cents', 'cfdi', 'xml_path', 'pdf_path', 'photo_path']), 'spent_on' => $line->spent_on?->toDateString()])->all())->toBe([
            ['id' => $hotel->id, 'phase' => LinePhase::Actual, 'paid_with' => PaidWith::Own, 'category_id' => $this->hotel->id, 'amount_cents' => 10_403_20, 'description' => null, 'deductible' => true, 'cfdi_uuid' => '5f8e2a1c-3b4d-4e6f-9a7b-1c2d3e4f5a6b', 'receipt_sha256' => null, 'issuer_rfc' => 'AAA010101AAA', 'issuer_name' => 'HOTEL DE PRUEBA', 'receiver_rfc' => 'XAXX010101000', 'cfdi_total_cents' => 10_403_20, 'cfdi' => ['taxes' => []], 'xml_path' => 'receipts/invoice.xml', 'pdf_path' => 'receipts/invoice.pdf', 'photo_path' => null, 'spent_on' => '2026-11-03'],
            ['id' => $taxi->id, 'phase' => LinePhase::Actual, 'paid_with' => PaidWith::Own, 'category_id' => $this->taxi->id, 'amount_cents' => 350_00, 'description' => 'Del aeropuerto', 'deductible' => false, 'cfdi_uuid' => null, 'receipt_sha256' => $taxi->receipt_sha256, 'issuer_rfc' => null, 'issuer_name' => null, 'receiver_rfc' => null, 'cfdi_total_cents' => null, 'cfdi' => null, 'xml_path' => null, 'pdf_path' => 'receipts/ticket.pdf', 'photo_path' => 'receipts/ticket.jpg', 'spent_on' => '2026-11-12'],
        ]);
});

it('takes an expense picked twice once, and the project it names', function (): void {
    $taxi = keptTicket();
    $project = ExpenseProject::factory()->create(['tenant_id' => $this->tenant->id]);

    $request = sendKept([$taxi->id, $taxi->id], projectId: $project->id);

    expect($request->project_id)->toBe($project->id)
        ->and($request->amount_cents)->toBe(350_00)
        ->and(ExpenseLine::query()->where('request_id', $request->id)->count())->toBe(1);
});

it('asks the SAT for each invoice once it is sent, only where it is switched on', function (bool $enabled): void {
    config(['expenses.sat_enabled' => $enabled]);
    $hotel = keptInvoice();
    $taxi = keptTicket();

    sendKept([$hotel->id, $taxi->id]);

    expect(ExpenseLine::query()->orderBy('cfdi_uuid')->pluck('sat_status', 'id')->all())->toBe([$hotel->id => $enabled ? SatStatus::Pending : null, $taxi->id => null])
        ->and(Queue::pushed(VerifyCfdi::class)->map(fn (VerifyCfdi $job): array => [$job->tenantId, $job->lineId])->all())->toBe($enabled ? [[$this->tenant->id, $hotel->id]] : []);
})->with(['switched on' => true, 'switched off' => false]);

it('refuses the request as a whole, and sends nothing', function (Closure $ids, string $refusal): void {
    $taxi = keptTicket();

    expect(draftsRefusal(fn () => sendKept($ids())))->toBe($refusal)
        ->and(ExpenseRequest::query()->count())->toBe(0)
        ->and(ExpenseDraft::query()->whereKey($taxi->id)->exists())->toBeTrue();
})->with([
    'nothing picked' => [fn (): array => [], 'no_lines'],
    '21 expenses' => [fn (): array => [...array_map(fn (): string => keptTicket()->id, range(1, 20)), (string) Str::uuid()], 'too_many_lines'],
    'a colleague\'s' => [fn (): array => [keptTicket()->id, ExpenseDraft::factory()->create(['tenant_id' => test()->tenant->id, 'category_id' => test()->taxi->id])->id], 'draft_gone'],
    'another company\'s' => [fn (): array => [keptTicket()->id, ExpenseDraft::factory()->create()->id], 'draft_gone'],
    'one gone' => [fn (): array => [keptTicket()->id, (string) Str::uuid()], 'draft_gone'],
]);

it('takes 20 expenses', function (): void {
    expect(sendKept(array_map(fn (): string => keptTicket()->id, range(1, 20)))->amount_cents)->toBe(20 * 350_00);
});

it('refuses a project archived', function (): void {
    $taxi = keptTicket();

    expect(draftsRefusal(fn () => sendKept([$taxi->id], projectId: ExpenseProject::factory()->archived()->create(['tenant_id' => $this->tenant->id])->id)))->toBe('project_unavailable');
});

it('sends nothing while the person\'s work center has Gastos off', function (): void {
    $taxi = keptTicket();
    ExpenseCenter::query()->delete();

    expect(draftsRefusal(fn () => sendKept([$taxi->id])))->toBe('center_disabled')
        ->and(ExpenseDraft::query()->whereKey($taxi->id)->exists())->toBeTrue();
});

it('refuses every expense that cannot be sent at once, by its id, in the order of the request, and sends nothing', function (): void {
    $waiting = keptTicket(['spent_on' => '2026-11-01', 'receipt_sha256' => null, 'photo_path' => null]);
    $archived = keptTicket(['spent_on' => '2026-11-02', 'category_id' => ExpenseCategory::factory()->archived()->create(['tenant_id' => $this->tenant->id])->id]);
    $elsewhere = keptInvoice(['spent_on' => '2026-11-03', 'receiver_rfc' => 'BBB010101BBB']);
    $used = keptTicket(['spent_on' => '2026-11-04']);
    ExpenseLine::factory()->actual()->create(['tenant_id' => $this->tenant->id, 'category_id' => $this->taxi->id])->forceFill(['receipt_sha256' => $used->receipt_sha256])->save();
    $fine = keptTicket(['spent_on' => '2026-11-05']);

    expect(sendRefusals(fn () => sendKept([$fine->id, $used->id, $elsewhere->id, $archived->id, $waiting->id])))->toBe([
        ['id' => $waiting->id, 'reason' => 'receipt_missing'],
        ['id' => $archived->id, 'reason' => 'category_unavailable'],
        ['id' => $elsewhere->id, 'reason' => 'invoice_other_company'],
        ['id' => $used->id, 'reason' => 'receipt_used'],
    ])
        ->and(ExpenseRequest::query()->where('kind', RequestKind::Reimbursement)->where('employee_id', $this->ana->id)->count())->toBe(0)
        ->and(ExpenseDraft::query()->where('employee_id', $this->ana->id)->count())->toBe(5);
});

it('refuses an invoice a live line holds, never one a voided line held', function (bool $voided, ?array $refusals): void {
    $hotel = keptInvoice();
    ExpenseLine::factory()->invoiced('5f8e2a1c-3b4d-4e6f-9a7b-1c2d3e4f5a6b')->create(['tenant_id' => $this->tenant->id, 'category_id' => $this->taxi->id, 'voided_at' => $voided ? now() : null]);

    expect(sendRefusals(fn () => sendKept([$hotel->id])))->toBe($refusals === null ? null : [['id' => $hotel->id, ...$refusals]]);
})->with([
    'live' => [false, ['reason' => 'invoice_used']],
    'voided' => [true, null],
]);

it('checks the invoice against the company of the person\'s work center now', function (): void {
    $hotel = keptInvoice();
    $this->tenant->forceFill(['rfc' => 'BBB010101BBB'])->save();

    expect(sendRefusals(fn () => sendKept([$hotel->id])))->toBe([['id' => $hotel->id, 'reason' => 'invoice_other_company']]);
});

it('counts the cap without invoice of the request in the order spent_on, created_at, id, and asks why of what goes past', function (): void {
    ExpensePolicy::factory()->create(['tenant_id' => $this->tenant->id, 'no_invoice_request_cap_cents' => 600_00]);
    $this->travelTo('2026-11-18 17:00:00');
    $later = keptTicket(['spent_on' => '2026-11-10', 'amount_cents' => 300_00]);
    $this->travelTo('2026-11-18 16:00:00');
    $first = keptTicket(['spent_on' => '2026-11-10', 'amount_cents' => 300_00]);
    $last = keptTicket(['spent_on' => '2026-11-11', 'amount_cents' => 1_00]);
    // An invoice never counts without invoice.
    keptInvoice(['spent_on' => '2026-11-01']);

    expect(sendRefusals(fn () => sendKept([$last->id, $later->id, $first->id])))->toBe([['id' => $last->id, 'reason' => 'overrun_reason_missing']]);
});

it('counts no expense still without its receipt against the cap without invoice of the request', function (): void {
    ExpensePolicy::factory()->create(['tenant_id' => $this->tenant->id, 'no_invoice_request_cap_cents' => 600_00]);
    $waiting = keptTicket(['spent_on' => '2026-11-09', 'amount_cents' => 500_00, 'photo_path' => null, 'pdf_path' => null, 'receipt_sha256' => null]);
    $ticket = keptTicket(['spent_on' => '2026-11-10', 'amount_cents' => 300_00]);

    expect(sendRefusals(fn () => sendKept([$waiting->id, $ticket->id])))->toBe([['id' => $waiting->id, 'reason' => 'receipt_missing']]);
});

it('marks each line by the policy in force, keeping why it goes past: the one written now over the one it kept', function (): void {
    $policy = ExpensePolicy::factory()->create(['tenant_id' => $this->tenant->id, 'no_invoice_cap_cents' => 300_00]);
    ExpensePolicyCap::factory()->create(['tenant_id' => $this->tenant->id, 'policy_id' => $policy->id, 'category_id' => $this->hotel->id, 'max_cents' => 10_000_00]);
    $hotel = keptInvoice(['overrun_reason' => 'Era el único']);
    $now = keptTicket(['overrun_reason' => 'Llovía']);
    $kept = keptTicket(['overrun_reason' => '  Llovía  ']);
    $under = keptTicket(['amount_cents' => 300_00]);

    $request = sendKept([$hotel->id, $now->id, $kept->id, $under->id], [$now->id => '  Era de noche  ', $kept->id => ' ']);

    expect(ExpenseLine::query()->where('request_id', $request->id)->get()->mapWithKeys(fn (ExpenseLine $line): array => [$line->id => [$line->exceeds_policy, $line->overrun_reason]])->all())->toEqual([
        $hotel->id => [true, 'Era el único'],
        $now->id => [true, 'Era de noche'],
        $kept->id => [true, 'Llovía'],
        $under->id => [false, null],
    ]);
});

it('refuses the expense whose invoice a line took between its check and its save, never failing', function (string $column, string $refusal): void {
    $draft = $column === 'cfdi_uuid' ? keptInvoice() : keptTicket();
    $other = keptTicket(['spent_on' => '2026-11-11']);
    ExpenseLine::creating(function (ExpenseLine $line) use ($draft, $column): void {
        $holder = ExpenseLine::factory()->actual()->state(['tenant_id' => $line->tenant_id, 'category_id' => $line->category_id]);
        $line->id === $draft->id && ExpenseLine::withoutEvents(fn () => $column === 'cfdi_uuid'
            ? $holder->invoiced((string) $line->cfdi_uuid)->create()
            : $holder->create()->forceFill(['receipt_sha256' => $line->receipt_sha256])->save());
    });

    expect(sendRefusals(fn () => sendKept([$draft->id, $other->id])))->toBe([['id' => $draft->id, 'reason' => $refusal]])
        ->and(ExpenseDraft::query()->whereKey([$draft->id, $other->id])->count())->toBe(2);
})->with([
    'its invoice' => ['cfdi_uuid', 'invoice_used'],
    'its ticket' => ['receipt_sha256', 'receipt_used'],
]);

it('lets any other violation through', function (): void {
    $taxi = keptTicket();
    ExpenseLine::creating(function (ExpenseLine $line): void {
        ExpenseLine::withoutEvents(fn () => ExpenseLine::factory()->actual()->create(['id' => $line->id, 'tenant_id' => $line->tenant_id, 'category_id' => $line->category_id]));
    });

    expect(fn () => sendKept([$taxi->id]))->toThrow(fn (UniqueConstraintViolationException $violation) => expect($violation->index)->toBe('expense_lines_pkey'))
        ->and(ExpenseDraft::query()->whereKey($taxi->id)->exists())->toBeTrue();
});

it('logs the request by ids and counts, never its reason', function (): void {
    Log::spy();
    $ids = [keptTicket()->id, keptTicket()->id];

    $request = sendKept($ids);

    Log::shouldHaveReceived('info')->once()->with('expenses.request_submitted', [
        'request_id' => $request->id,
        'employee_id' => $this->ana->id,
        'kind' => 'reimbursement',
        'status' => 'in_review',
        'lines' => 2,
        'required_levels' => $request->required_levels,
    ]);
});

it('takes the lock of the person, then of each receipt it moves', function (string $lock, Closure $bindings): void {
    $hotel = keptInvoice();
    $taxi = keptTicket(['receipt_sha256' => str_repeat('a', 64)]);
    LockProbe::hold($lock, $bindings());

    expect(fn () => sendKept([$hotel->id, $taxi->id]))->toThrow(fn (QueryException $timeout) => expect($timeout->getCode())->toBe('55P03'));
})->with([
    'the person' => [PersonLock::TAKE, fn (): array => [PersonLock::key(test()->ana->id)]],
    'the invoice' => [ReceiptLock::TAKE, fn (): array => ReceiptLock::keysInOrder(test()->tenant->id, ['5f8e2a1c-3b4d-4e6f-9a7b-1c2d3e4f5a6b'])],
    'the ticket' => [ReceiptLock::TAKE, fn (): array => ReceiptLock::keysInOrder(test()->tenant->id, [str_repeat('a', 64)])],
]);
