<?php

declare(strict_types=1);

use App\Models\AuditEntry;
use App\Modules\Expenses\Actions\AcceptUpToCap;
use App\Modules\Expenses\Data\Decider;
use App\Modules\Expenses\Enums\LineStatus;
use App\Modules\Expenses\Enums\RequestStatus;
use App\Modules\Expenses\Exceptions\AlreadyDecided;
use App\Modules\Expenses\Models\ExpenseCategory;
use App\Modules\Expenses\Models\ExpenseLine;
use App\Modules\Expenses\Models\ExpensePolicy;
use App\Modules\Expenses\Models\ExpensePolicyCap;
use App\Modules\Expenses\Models\ExpenseRequest;
use App\Modules\Organization\Models\Employee;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;

mutates(AcceptUpToCap::class);

// A receipt over the cap of its policy may be accepted for the cap (decided by Victor, 2026-11-28): the difference is the
// person's. The policy says whether it may; turned off, a receipt is accepted whole or rejected.

beforeEach(function (): void {
    workIn($this->tenant = Tenant::factory()->create(['slug' => 'acme']));
    $this->travelTo('2026-11-20 18:00:00');
    Queue::fake();
    $this->ana = Employee::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'Ana Solís', 'email' => 'ana@acme.test']);
    $this->carla = accountantOf($this->tenant);
    $this->owner = inRoster(ownerOf($this->tenant), $this->tenant);
    $this->meals = ExpenseCategory::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'Alimentos']);
    $this->taxi = ExpenseCategory::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'Transporte']);
    $this->policy = ExpensePolicy::factory()->create(['tenant_id' => $this->tenant->id]);
    ExpensePolicyCap::factory()->create(['tenant_id' => $this->tenant->id, 'policy_id' => $this->policy->id, 'category_id' => $this->meals->id, 'max_cents' => 1_000_00]);
});

/** A reimbursement of Ana in review, with one line of each amount: meals unless said. */
function overCap(int ...$cents): ExpenseRequest
{
    $request = ExpenseRequest::factory()->reimbursement()->status(RequestStatus::InReview)->create(['tenant_id' => test()->tenant->id, 'employee_id' => test()->ana->id, 'amount_cents' => array_sum($cents)]);

    foreach ($cents as $amount) {
        ExpenseLine::factory()->actual()->create(['tenant_id' => test()->tenant->id, 'request_id' => $request->id, 'category_id' => test()->meals->id, 'amount_cents' => $amount, 'photo_path' => 'receipts/ticket.jpg', 'exceeds_policy' => $amount > 1_000_00]);
    }

    return $request;
}

function firstLine(ExpenseRequest $request): ExpenseLine
{
    return ExpenseLine::query()->where('request_id', $request->id)->orderBy('amount_cents', 'desc')->firstOrFail();
}

function acceptUpToCap(ExpenseLine $line, ?Decider $by = null): ExpenseLine
{
    return resolve(AcceptUpToCap::class)->handle($line->id, $by ?? Decider::accountant(test()->carla->id));
}

it('accepts a receipt of $1,245 for its cap of $1,000, keeps that it was partial, and logs and audits it', function (): void {
    Log::spy();
    $request = overCap(1_245_00, 300_00);

    $line = acceptUpToCap(firstLine($request))->fresh();

    expect($line?->only(['status', 'accepted_cents', 'amount_cents']))->toBe(['status' => LineStatus::Accepted, 'accepted_cents' => 1_000_00, 'amount_cents' => 1_245_00])
        ->and($line?->recognizedCents())->toBe(1_000_00)
        ->and($request->refresh()->status)->toBe(RequestStatus::InReview);
    $entry = AuditEntry::query()->sole();
    expect($entry->event)->toBe('expenses.receipt_accepted')
        ->and($entry->metadata)->toEqual(['employee_id' => $this->ana->id, 'line_id' => $line?->id, 'amount_cents' => 1_245_00, 'accepted_cents' => 1_000_00, 'partial' => true]);
    Log::shouldHaveReceived('info')->with('expenses.receipt_reviewed', Mockery::on(fn (array $context): bool => $context['partial'] === true && $context['accepted'] === true && $context['accepted_cents'] === 1_000_00));
});

it('keeps when a receipt was accepted up to its cap (C-29)', function (): void {
    expect(acceptUpToCap(firstLine(overCap(1_245_00)))->fresh()?->reviewed_at?->toIso8601String())->toBe(now()->toIso8601String());
});

it('takes the lower cap of a receipt without invoice: the one without invoice of the policy', function (): void {
    $this->policy->update(['no_invoice_cap_cents' => 800_00]);

    expect(acceptUpToCap(firstLine(overCap(1_245_00)))->fresh()?->accepted_cents)->toBe(800_00);
});

it('takes the cap of its category for a receipt with invoice, never the one without invoice', function (): void {
    $this->policy->update(['no_invoice_cap_cents' => 800_00]);
    $line = firstLine(overCap(1_245_00));
    $line->forceFill(['cfdi_uuid' => '6F1C2D8A-5B0E-4C1F-9A7E-3D2B1C0FA92E', 'issuer_rfc' => 'AAA010101AAA', 'receiver_rfc' => 'XAXX010101000', 'cfdi_total_cents' => 1_245_00, 'xml_path' => 'receipts/a.xml', 'deductible' => true])->save();

    expect(acceptUpToCap($line)->fresh()?->accepted_cents)->toBe(1_000_00);
});

it('closes the review once the last receipt is accepted up to its cap: a reimbursement is approved for what was recognized', function (): void {
    $request = overCap(1_245_00);

    acceptUpToCap(firstLine($request));

    expect($request->refresh()->status)->toBe(RequestStatus::Approved);
});

it('refuses with a 422 a receipt not over its cap, one without a cap, and any under a policy that turned it off', function (Closure $line): void {
    $line = $line();

    expect(fn () => acceptUpToCap($line))->toThrow(ValidationException::class);
    expect($line->fresh()?->only(['status', 'accepted_cents']))->toBe(['status' => LineStatus::Pending, 'accepted_cents' => null]);
})->with([
    'exactly the cap' => [fn () => firstLine(overCap(1_000_00))],
    'below the cap' => [fn () => firstLine(overCap(999_99))],
    'a category without a cap' => [fn () => ExpenseLine::factory()->actual()->create(['tenant_id' => test()->tenant->id, 'request_id' => overCap(300_00)->id, 'category_id' => test()->taxi->id, 'amount_cents' => 5_000_00])],
    'turned off' => [function () {
        test()->policy->update(['accept_up_to_cap' => false]);

        return firstLine(overCap(1_245_00));
    }],
]);

it('accepts a receipt one cent over its cap for the cap', function (): void {
    expect(acceptUpToCap(firstLine(overCap(1_000_01)))->fresh()?->accepted_cents)->toBe(1_000_00);
});

it('keeps the owner accepting up to the cap in place of accounting in the audit trail', function (): void {
    $line = firstLine(overCap(1_245_00));

    acceptUpToCap($line, Decider::owner($this->owner->id));

    $entry = AuditEntry::query()->sole();
    expect($entry->event)->toBe('expenses.decided_by_owner')
        ->and($entry->metadata)->toEqual(['employee_id' => $this->ana->id, 'line_id' => $line->id, 'amount_cents' => 1_245_00, 'accepted_cents' => 1_000_00, 'partial' => true, 'accepted' => true]);
});

it('accepts once: the second answer is told it was answered', function (): void {
    $line = firstLine(overCap(1_245_00, 300_00));
    acceptUpToCap($line);

    expect(fn () => acceptUpToCap($line))->toThrow(AlreadyDecided::class)
        ->and(AuditEntry::query()->count())->toBe(1);
});

it('never lets an accountant accept a receipt of what they asked for themself', function (): void {
    $this->carla->forceFill(['email' => 'Ana@Acme.test'])->save();
    $line = firstLine(overCap(1_245_00));

    expect(fn () => acceptUpToCap($line))->toThrow(AuthorizationException::class);
    expect($line->fresh()?->status)->toBe(LineStatus::Pending);
});

it('accepts up to the cap from the panel, for accounting only, and answers 404 for another company or another request', function (): void {
    $request = overCap(1_245_00, 300_00);
    $line = firstLine($request);
    $url = fn (ExpenseRequest $of, ExpenseLine $receipt): string => route('tenant.expenses.lines.accept-up-to-cap', [$this->tenant, $of->id, $receipt->id]);

    $this->actingAs(memberOf($this->tenant, TenantRole::Hr))->post($url($request, $line))->assertForbidden();
    $this->actingAs($this->carla)->post($url(overCap(300_00), $line))->assertNotFound();
    $foreign = ExpenseLine::factory()->actual()->create();
    $this->actingAs($this->carla)->post(route('tenant.expenses.lines.accept-up-to-cap', [$this->tenant, $foreign->request_id, $foreign->id]))->assertNotFound();
    expect($line->fresh()?->status)->toBe(LineStatus::Pending);

    $this->actingAs($this->carla)->post($url($request, $line))->assertRedirect(route('tenant.expenses.requests.show', [$this->tenant, $request->id]))
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Comprobante aceptado por $1,000.00'."\u{A0}MXN."]);
    expect($line->fresh()?->accepted_cents)->toBe(1_000_00);
});

it('answers 422 from the panel when the policy turned it off', function (): void {
    $this->policy->update(['accept_up_to_cap' => false]);
    $request = overCap(1_245_00);

    $this->actingAs($this->carla)->post(route('tenant.expenses.lines.accept-up-to-cap', [$this->tenant, $request->id, firstLine($request)->id]), [], ['Accept' => 'application/json'])
        ->assertUnprocessable();
});

/** An advance of Ana given for `$released`, its proof in review with one line of meals of each amount. */
function provenOverCap(int $released, int ...$cents): ExpenseRequest
{
    $advance = ExpenseRequest::factory()->status(RequestStatus::InReview)->create(['tenant_id' => test()->tenant->id, 'employee_id' => test()->ana->id, 'amount_cents' => $released, 'released_cents' => $released]);

    foreach ($cents as $amount) {
        ExpenseLine::factory()->actual()->create(['tenant_id' => test()->tenant->id, 'request_id' => $advance->id, 'category_id' => test()->meals->id, 'amount_cents' => $amount, 'photo_path' => 'receipts/ticket.jpg']);
    }

    return $advance;
}

it('sets what was recognized against what was given: of $1,500 given, $1,245 accepted for $1,000 and $300 leave $200 to return', function (): void {
    $advance = provenOverCap(1_500_00, 1_245_00, 300_00);
    acceptUpToCap(firstLine($advance));
    resolve(App\Modules\Expenses\Actions\ReviewLine::class)->handle(ExpenseLine::query()->where('request_id', $advance->id)->where('amount_cents', 300_00)->sole()->id, true, Decider::accountant($this->carla->id), null);

    expect($advance->refresh()->status)->toBe(RequestStatus::Approved)
        ->and(App\Modules\Expenses\Support\ProofClosing::proven($advance->id))->toBe(1_300_00)
        ->and(App\Modules\Expenses\Support\ProofClosing::owed($advance))->toBe(200_00);
});

it('asks for no shortfall when what was recognized covers only what was given', function (): void {
    $advance = provenOverCap(1_000_00, 1_245_00);

    acceptUpToCap(firstLine($advance));

    expect($advance->refresh()->status)->toBe(RequestStatus::Settled)
        ->and(ExpenseRequest::query()->where('parent_request_id', $advance->id)->exists())->toBeFalse();
});

it('asks for the shortfall of what was recognized, never of what was claimed', function (): void {
    $advance = provenOverCap(500_00, 1_245_00);

    acceptUpToCap(firstLine($advance));

    expect(ExpenseRequest::query()->where('parent_request_id', $advance->id)->sole()->amount_cents)->toBe(500_00);
});

it('pays of a reimbursement what was recognized, and keeps that in the audit trail of its payment', function (): void {
    $request = overCap(1_245_00, 300_00);
    acceptUpToCap(firstLine($request));
    resolve(App\Modules\Expenses\Actions\ReviewLine::class)->handle(ExpenseLine::query()->where('request_id', $request->id)->where('amount_cents', 300_00)->sole()->id, true, Decider::accountant($this->carla->id), null);

    resolve(App\Modules\Expenses\Actions\MarkPaid::class)->handle($request->id, Decider::accountant($this->carla->id));

    expect(App\Modules\Expenses\Support\ProofClosing::toPay($request->refresh()))->toBe(1_300_00)
        ->and(AuditEntry::query()->where('event', 'expenses.marked_paid')->sole()->metadata)->toMatchArray(['amount_cents' => 1_545_00, 'paid_cents' => 1_300_00]);
});
