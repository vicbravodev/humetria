<?php

declare(strict_types=1);

use App\Modules\Expenses\Actions\AttachDraftReceipt;
use App\Modules\Expenses\Actions\DeleteDraft;
use App\Modules\Expenses\Models\ExpenseCenter;
use App\Modules\Expenses\Models\ExpenseDraft;
use App\Modules\Expenses\Support\PersonLock;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Tests\Support\LockProbe;

mutates(DeleteDraft::class);

// The person drops an expense they kept to ask for later (plan «Por enviar», §3): it goes with its receipt, whose room is
// given back, and its invoice is free to be used again.

beforeEach(function (): void {
    draftsCompany();
    $this->draft = ExpenseDraft::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'category_id' => $this->taxi->id]);
});

afterEach(fn () => LockProbe::release());

function deleteDraft(?string $draftId = null): void
{
    resolve(DeleteDraft::class)->handle($draftId ?? test()->draft->id, test()->ana->id);
}

it('drops it with its receipt, and gives its room back', function (): void {
    $kept = resolve(AttachDraftReceipt::class)->handle($this->draft->id, $this->ana->id, expenseInvoice(), draftsFixture('policy.pdf'), null);

    deleteDraft();

    expect(ExpenseDraft::query()->whereKey($this->draft->id)->exists())->toBeFalse()
        ->and(Storage::disk('fake-expense_files')->exists($kept->xml_path ?? ''))->toBeFalse()
        ->and(Storage::disk('fake-expense_files')->exists($kept->pdf_path ?? ''))->toBeFalse()
        ->and(draftsRoomTaken())->toBe(0);
});

it('drops one that waited for its receipt', function (): void {
    deleteDraft();

    expect(ExpenseDraft::query()->whereKey($this->draft->id)->exists())->toBeFalse();
});

it('drops nothing while the person\'s work center has Gastos off', function (): void {
    ExpenseCenter::query()->delete();

    expect(draftsRefusal(fn () => deleteDraft()))->toBe('center_disabled')
        ->and(ExpenseDraft::query()->whereKey($this->draft->id)->exists())->toBeTrue();
});

it('never reaches an expense someone else keeps, of this company or another', function (string $draftId): void {
    expect(fn () => deleteDraft($draftId))->toThrow(ModelNotFoundException::class)
        ->and(ExpenseDraft::query()->withoutGlobalScopes()->whereKey($draftId)->exists())->toBeTrue();
})->with([
    'a colleague' => [fn () => ExpenseDraft::factory()->create(['tenant_id' => test()->tenant->id, 'category_id' => test()->taxi->id])->id],
    'another company' => [fn () => ExpenseDraft::factory()->create()->id],
]);

it('logs by its id', function (): void {
    Log::spy();

    deleteDraft();

    Log::shouldHaveReceived('info')->once()->with('expenses.draft_deleted', ['draft_id' => $this->draft->id]);
});

it('takes the lock of the person before it drops anything', function (): void {
    LockProbe::hold(PersonLock::TAKE, [PersonLock::key($this->ana->id)]);

    expect(fn () => deleteDraft())->toThrow(fn (QueryException $timeout) => expect($timeout->getCode())->toBe('55P03'))
        ->and(ExpenseDraft::query()->whereKey($this->draft->id)->exists())->toBeTrue();
});
