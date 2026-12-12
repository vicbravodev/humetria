<?php

declare(strict_types=1);

use App\Modules\Expenses\Actions\UpdateDraft;
use App\Modules\Expenses\Data\DraftChanges;
use App\Modules\Expenses\Models\ExpenseCategory;
use App\Modules\Expenses\Models\ExpenseCenter;
use App\Modules\Expenses\Models\ExpenseDraft;
use App\Modules\Expenses\Models\ExpensePolicy;
use App\Modules\Expenses\Models\ExpensePolicyCap;
use App\Modules\Expenses\Support\PersonLock;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Log;
use Tests\Support\LockProbe;

mutates(UpdateDraft::class);

// What the person changes of an expense kept to ask for later (plan «Por enviar», §3): its amount (never above its
// invoice), category, day, description and why it went past the policy. Its receipt changes with AttachDraftReceipt.

beforeEach(function (): void {
    draftsCompany();
    $this->draft = ExpenseDraft::factory()->create([
        'tenant_id' => $this->tenant->id,
        'employee_id' => $this->ana->id,
        'category_id' => $this->taxi->id,
        'description' => 'Del aeropuerto',
        'overrun_reason' => 'Llovía',
        'touched_at' => '2026-08-01 12:00:00',
        'prune_warned_at' => '2026-11-01 12:00:00',
    ]);
});

afterEach(fn () => LockProbe::release());

function updateDraft(DraftChanges $changes, ?string $draftId = null): ExpenseDraft
{
    return resolve(UpdateDraft::class)->handle($draftId ?? test()->draft->id, test()->ana->id, $changes);
}

it('changes what it is given, touched now and warned of nothing anymore', function (): void {
    $draft = updateDraft(new DraftChanges(amountCents: 420_00, categoryId: $this->hotel->id, spentOn: CarbonImmutable::parse('2026-11-18'), description: '  Hotel en Monterrey  ', overrunReason: '  Era el único  '))->fresh();

    expect($draft?->only(['amount_cents', 'category_id', 'description', 'overrun_reason', 'prune_warned_at']))->toBe([
        'amount_cents' => 420_00,
        'category_id' => $this->hotel->id,
        'description' => 'Hotel en Monterrey',
        'overrun_reason' => 'Era el único',
        'prune_warned_at' => null,
    ])
        ->and($draft?->spent_on->toDateString())->toBe('2026-11-18')
        ->and($draft?->touched_at->toIso8601String())->toBe(now()->toIso8601String());
});

it('keeps what it is not given', function (): void {
    $draft = updateDraft(new DraftChanges)->fresh();

    expect($draft?->only(['amount_cents', 'category_id', 'description', 'overrun_reason']))->toBe([
        'amount_cents' => 350_00,
        'category_id' => $this->taxi->id,
        'description' => 'Del aeropuerto',
        'overrun_reason' => 'Llovía',
    ])->and($draft?->spent_on->toDateString())->toBe('2026-11-10');
});

it('takes off the description and why it went past when they come blank', function (): void {
    expect(updateDraft(new DraftChanges(description: '  ', overrunReason: ''))->fresh()?->only(['description', 'overrun_reason']))->toBe(['description' => null, 'overrun_reason' => null]);
});

it('refuses what it cannot keep, and changes nothing', function (DraftChanges $changes, string $refusal): void {
    expect(draftsRefusal(fn () => updateDraft($changes)))->toBe($refusal)
        ->and($this->draft->fresh()?->only(['amount_cents', 'category_id']))->toBe(['amount_cents' => 350_00, 'category_id' => $this->taxi->id]);
})->with([
    'nothing spent' => [fn () => new DraftChanges(amountCents: 0), 'amount_not_positive'],
    'tomorrow in Mexico City' => [fn () => new DraftChanges(spentOn: CarbonImmutable::parse('2026-11-19')), 'spent_on_future'],
    'an archived category' => [fn () => new DraftChanges(categoryId: ExpenseCategory::factory()->archived()->create(['tenant_id' => test()->tenant->id])->id), 'category_unavailable'],
]);

it('keeps a category archived since it was kept while another thing changes', function (): void {
    $this->taxi->forceFill(['archived_at' => now()])->save();

    expect(updateDraft(new DraftChanges(amountCents: 300_00))->amount_cents)->toBe(300_00);
});

it('takes an amount up to the total of its invoice, never above it', function (int $amount, ?string $refusal): void {
    $this->draft->forceFill(['cfdi_uuid' => '5f8e2a1c-3b4d-4e6f-9a7b-1c2d3e4f5a6b', 'issuer_rfc' => 'AAA010101AAA', 'receiver_rfc' => 'XAXX010101000', 'cfdi_total_cents' => 10_403_20, 'xml_path' => 'receipts/x.xml', 'deductible' => true])->save();

    expect(draftsRefusal(fn () => updateDraft(new DraftChanges(amountCents: $amount))))->toBe($refusal);
})->with([
    'the total' => [10_403_20, null],
    'a cent above' => [10_403_21, 'invoice_short'],
]);

it('marks it again by what it says now: the cap of its category, and of a ticket without invoice', function (bool $ticket, int $amount, bool $exceeds): void {
    $policy = ExpensePolicy::factory()->create(['tenant_id' => $this->tenant->id, 'no_invoice_cap_cents' => 200_00]);
    ExpensePolicyCap::factory()->create(['tenant_id' => $this->tenant->id, 'policy_id' => $policy->id, 'category_id' => $this->hotel->id, 'max_cents' => 300_00]);
    $this->draft->forceFill(['exceeds_policy' => true, 'photo_path' => $ticket ? 'receipts/t.jpg' : null])->save();

    expect(updateDraft(new DraftChanges(amountCents: $amount, categoryId: $this->hotel->id))->exceeds_policy)->toBe($exceeds);
})->with([
    'no receipt, at the cap of its category' => [false, 300_00, false],
    'no receipt, above it' => [false, 300_01, true],
    'a ticket under both' => [true, 200_00, false],
    'a ticket past the cap without invoice' => [true, 200_01, true],
]);

it('changes nothing while the person\'s work center has Gastos off', function (): void {
    ExpenseCenter::query()->delete();

    expect(draftsRefusal(fn () => updateDraft(new DraftChanges(amountCents: 1_00))))->toBe('center_disabled')
        ->and($this->draft->fresh()?->amount_cents)->toBe(350_00);
});

it('never reaches an expense someone else keeps, of this company or another', function (string $draftId): void {
    expect(fn () => updateDraft(new DraftChanges(amountCents: 1_00), $draftId))->toThrow(ModelNotFoundException::class)
        ->and(ExpenseDraft::query()->withoutGlobalScopes()->whereKey($draftId)->value('amount_cents'))->toBe(350_00);
})->with([
    'a colleague' => [fn () => ExpenseDraft::factory()->create(['tenant_id' => test()->tenant->id, 'category_id' => test()->taxi->id])->id],
    'another company' => [fn () => ExpenseDraft::factory()->create()->id],
]);

it('logs by ids and marks, never what it says', function (): void {
    Log::spy();

    updateDraft(new DraftChanges(description: 'Consulta con mi oncólogo'));

    Log::shouldHaveReceived('info')->once()->with('expenses.draft_updated', ['draft_id' => $this->draft->id, 'exceeds_policy' => false]);
});

it('takes the lock of the person before it checks anything', function (): void {
    LockProbe::hold(PersonLock::TAKE, [PersonLock::key($this->ana->id)]);

    expect(fn () => updateDraft(new DraftChanges(amountCents: 0)))->toThrow(fn (QueryException $timeout) => expect($timeout->getCode())->toBe('55P03'));
});
