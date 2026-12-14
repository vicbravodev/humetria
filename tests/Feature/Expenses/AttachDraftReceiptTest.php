<?php

declare(strict_types=1);

use App\Modules\Expenses\Actions\AttachDraftReceipt;
use App\Modules\Expenses\Models\ExpenseCenter;
use App\Modules\Expenses\Models\ExpenseDraft;
use App\Modules\Expenses\Models\ExpenseLine;
use App\Modules\Expenses\Models\ExpensePolicy;
use App\Modules\Expenses\Models\ExpensePolicyCap;
use App\Modules\Expenses\Models\ExpenseRequest;
use App\Modules\Expenses\Support\PersonLock;
use App\Modules\Expenses\Support\ReceiptLock;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Tests\Support\LockProbe;

mutates(AttachDraftReceipt::class);

// The receipt of an expense kept to ask for later (plan «Por enviar», §3): given once it was kept without one, or instead of
// the one it had, whose files go once the new ones are kept. Its invoice is held for the company as any other.

beforeEach(function (): void {
    draftsCompany();
    $this->draft = ExpenseDraft::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'category_id' => $this->taxi->id, 'touched_at' => '2026-08-01 12:00:00', 'prune_warned_at' => '2026-11-01 12:00:00']);
});

afterEach(fn () => LockProbe::release());

function attachToDraft(?string $xml = null, ?string $pdf = null, ?string $photo = null, ?string $draftId = null): ExpenseDraft
{
    return resolve(AttachDraftReceipt::class)->handle($draftId ?? test()->draft->id, test()->ana->id, $xml, $pdf, $photo);
}

function draftReceipts(): Illuminate\Contracts\Filesystem\Filesystem
{
    return Storage::disk('fake-expense_files');
}

/** A file in the scratch dir with these bytes. */
function draftReceiptWith(string $bytes): string
{
    $path = (string) tempnam(sys_get_temp_dir(), 'receipt');
    file_put_contents($path, $bytes);

    return $path;
}

it('gives a photo to what waited for its receipt: touched now, and warned of nothing anymore', function (): void {
    $draft = attachToDraft(photo: draftsFixture('photo.jpg'))->fresh();

    expect($draft?->only(['category_id', 'deductible', 'cfdi_uuid', 'xml_path', 'pdf_path', 'prune_warned_at']))->toBe([
        'category_id' => $this->taxi->id,
        'deductible' => false,
        'cfdi_uuid' => null,
        'xml_path' => null,
        'pdf_path' => null,
        'prune_warned_at' => null,
    ])
        ->and($draft?->touched_at->toIso8601String())->toBe(now()->toIso8601String())
        ->and($draft?->receipt_sha256)->toBe(hash_file('sha256', draftsFixture('photo.jpg')))
        ->and($draft?->photo_path)->toMatch("#^receipts/{$this->tenant->id}/[0-9a-f-]{36}\\.jpg$#")
        ->and(draftsRoomTaken())->toBe(draftReceipts()->size($draft->photo_path ?? ''));
});

it('gives it a stamped CFDI to the company with its PDF: deductible, with what the invoice says, in the category she chose', function (): void {
    $xml = expenseInvoice();

    $draft = attachToDraft($xml, draftsFixture('policy.pdf'))->fresh();

    expect($draft?->only(['category_id', 'cfdi_uuid', 'issuer_rfc', 'issuer_name', 'receiver_rfc', 'cfdi_total_cents', 'deductible', 'receipt_sha256', 'photo_path']))->toBe([
        'category_id' => $this->taxi->id,
        'cfdi_uuid' => '5f8e2a1c-3b4d-4e6f-9a7b-1c2d3e4f5a6b',
        'issuer_rfc' => 'AAA010101AAA',
        'issuer_name' => 'HOTEL DE PRUEBA',
        'receiver_rfc' => 'XAXX010101000',
        'cfdi_total_cents' => 10_403_20,
        'deductible' => true,
        'receipt_sha256' => null,
        'photo_path' => null,
    ])
        ->and(draftReceipts()->get($draft->xml_path ?? ''))->toBe(file_get_contents($xml))
        ->and($draft?->pdf_path)->toEndWith('.pdf')
        ->and($draft?->cfdi['paymentForm'] ?? null)->toBe('04');
});

it('replaces the receipt it had: nothing of the invoice stays, and the old files go with their room', function (): void {
    $old = attachToDraft(expenseInvoice(), draftsFixture('policy.pdf'));

    $draft = attachToDraft(photo: draftsFixture('photo.jpg'))->fresh();

    expect($draft?->only(['cfdi_uuid', 'issuer_rfc', 'issuer_name', 'receiver_rfc', 'cfdi_total_cents', 'cfdi', 'deductible', 'xml_path', 'pdf_path']))->toBe([
        'cfdi_uuid' => null,
        'issuer_rfc' => null,
        'issuer_name' => null,
        'receiver_rfc' => null,
        'cfdi_total_cents' => null,
        'cfdi' => null,
        'deductible' => false,
        'xml_path' => null,
        'pdf_path' => null,
    ])
        ->and(draftReceipts()->exists($old->xml_path ?? ''))->toBeFalse()
        ->and(draftReceipts()->exists($old->pdf_path ?? ''))->toBeFalse()
        ->and(draftReceipts()->allFiles())->toBe([$draft?->photo_path])
        ->and(draftsRoomTaken())->toBe(draftReceipts()->size($draft->photo_path ?? ''));
});

it('takes its own invoice again, now with the PDF it lacked', function (): void {
    attachToDraft(expenseInvoice());

    expect(attachToDraft(expenseInvoice(), draftsFixture('policy.pdf'))->pdf_path)->toEndWith('.pdf')
        ->and(draftReceipts()->allFiles())->toHaveCount(2);
});

it('takes its own ticket again', function (): void {
    attachToDraft(photo: draftsFixture('photo.jpg'));

    expect(attachToDraft(photo: draftsFixture('photo.jpg'))->photo_path)->not->toBeNull()
        ->and(draftReceipts()->allFiles())->toHaveCount(1);
});

it('takes an invoice up to the amount of the expense, never short of it', function (int $amount, ?string $refusal): void {
    $this->draft->forceFill(['amount_cents' => $amount])->save();

    expect(draftsRefusal(fn () => attachToDraft(expenseInvoice())))->toBe($refusal);
})->with([
    'the total' => [10_403_20, null],
    'a cent above' => [10_403_21, 'invoice_short'],
]);

it('refuses what it cannot take, and keeps the receipt it had', function (Closure $refused, string $refusal): void {
    $photo = attachToDraft(photo: draftsFixture('photo.png'))->photo_path;
    $room = draftsRoomTaken();

    expect(draftsRefusal(fn () => $refused()))->toBe($refusal)
        ->and($this->draft->fresh()?->photo_path)->toBe($photo)
        ->and(draftReceipts()->allFiles())->toBe([$photo])
        ->and(draftsRoomTaken())->toBe($room);
})->with([
    'nothing' => [fn () => attachToDraft(), 'receipt_missing'],
    'an XML that is no invoice' => [fn () => attachToDraft(draftReceiptWith('<no-soy-factura/>')), 'invoice_unreadable'],
    'an invoice to another company' => [fn () => attachToDraft(expenseInvoice(['XAXX010101000' => 'BBB010101BBB'])), 'invoice_other_company'],
    'a photo that is no photo' => [fn () => attachToDraft(photo: draftReceiptWith('no soy foto')), 'receipt_unreadable'],
    'a bad PDF beside the invoice' => [fn () => attachToDraft(expenseInvoice(), draftReceiptWith('texto plano')), 'receipt_unreadable'],
]);

it('refuses an invoice the company already holds, saying where without saying whose', function (Closure $holds, string $refusal): void {
    $holds();

    expect(draftsRefusal(fn () => attachToDraft(expenseInvoice())))->toBe($refusal)
        ->and($this->draft->fresh()?->cfdi_uuid)->toBeNull()
        ->and(draftReceipts()->allFiles())->toBe([]);
})->with([
    'in a line' => [fn () => ExpenseLine::factory()->invoiced('5F8E2A1C-3B4D-4E6F-9A7B-1C2D3E4F5A6B')->create(['tenant_id' => test()->tenant->id, 'request_id' => ExpenseRequest::factory()->reimbursement()->create(['tenant_id' => test()->tenant->id])->id, 'category_id' => test()->taxi->id]), 'invoice_used'],
    'in another expense she keeps' => [fn () => ExpenseDraft::factory()->invoiced('5f8e2a1c-3b4d-4e6f-9a7b-1c2d3e4f5a6b')->create(['tenant_id' => test()->tenant->id, 'employee_id' => test()->ana->id, 'category_id' => test()->taxi->id]), 'invoice_pending'],
    'in an expense someone else keeps' => [fn () => ExpenseDraft::factory()->invoiced('5f8e2a1c-3b4d-4e6f-9a7b-1c2d3e4f5a6b')->create(['tenant_id' => test()->tenant->id, 'category_id' => test()->taxi->id]), 'invoice_held'],
]);

it('refuses a ticket someone else keeps', function (): void {
    ExpenseDraft::factory()->ticket(hash_file('sha256', draftsFixture('photo.jpg')) ?: '')->create(['tenant_id' => $this->tenant->id, 'category_id' => $this->taxi->id]);

    expect(draftsRefusal(fn () => attachToDraft(photo: draftsFixture('photo.jpg'))))->toBe('receipt_used')
        ->and(draftReceipts()->allFiles())->toBe([])
        ->and(draftsRoomTaken())->toBe(0);
});

it('marks a ticket past the cap without invoice, and takes the mark off once its invoice comes', function (): void {
    ExpensePolicy::factory()->create(['tenant_id' => $this->tenant->id, 'no_invoice_cap_cents' => 300_00]);

    expect(attachToDraft(photo: draftsFixture('photo.jpg'))->exceeds_policy)->toBeTrue()
        ->and(attachToDraft(expenseInvoice())->exceeds_policy)->toBeFalse();
});

it('keeps the mark of the cap of its category whatever the receipt', function (): void {
    $policy = ExpensePolicy::factory()->create(['tenant_id' => $this->tenant->id]);
    ExpensePolicyCap::factory()->create(['tenant_id' => $this->tenant->id, 'policy_id' => $policy->id, 'category_id' => $this->taxi->id, 'max_cents' => 300_00]);

    expect(attachToDraft(expenseInvoice())->exceeds_policy)->toBeTrue();
});

it('changes nothing while the person\'s work center has Gastos off', function (): void {
    ExpenseCenter::query()->delete();

    expect(draftsRefusal(fn () => attachToDraft(photo: draftsFixture('photo.jpg'))))->toBe('center_disabled')
        ->and(draftReceipts()->allFiles())->toBe([]);
});

it('never reaches an expense someone else keeps, of this company or another', function (string $draftId): void {
    expect(fn () => attachToDraft(photo: draftsFixture('photo.jpg'), draftId: $draftId))->toThrow(ModelNotFoundException::class)
        ->and(draftReceipts()->allFiles())->toBe([]);
})->with([
    'a colleague' => [fn () => ExpenseDraft::factory()->create(['tenant_id' => test()->tenant->id, 'category_id' => test()->taxi->id])->id],
    'another company' => [fn () => ExpenseDraft::factory()->create()->id],
]);

it('leaves nothing behind, and the old receipt where it was, when the expense cannot be saved', function (): void {
    $old = attachToDraft(photo: draftsFixture('photo.png'))->photo_path;
    $room = draftsRoomTaken();
    ExpenseDraft::saving(fn () => throw new RuntimeException('database down'));

    expect(fn () => attachToDraft(pdf: draftsFixture('policy.pdf')))->toThrow(RuntimeException::class, 'database down')
        ->and(draftReceipts()->allFiles())->toBe([$old])
        ->and(draftsRoomTaken())->toBe($room);
});

it('logs by ids and marks, never the file', function (): void {
    Log::spy();

    attachToDraft(photo: draftsFixture('photo.jpg'));

    Log::shouldHaveReceived('info')->once()->with('expenses.draft_receipt_attached', ['draft_id' => $this->draft->id, 'files' => 1, 'deductible' => false, 'exceeds_policy' => false]);
});

it('takes the lock of the person, then of the receipt, before it checks anything', function (string $lock, array $bindings): void {
    LockProbe::hold($lock, $bindings);

    expect(fn () => attachToDraft(expenseInvoice()))->toThrow(fn (QueryException $timeout) => expect($timeout->getCode())->toBe('55P03'));
})->with([
    'the person' => [PersonLock::TAKE, fn (): array => [PersonLock::key(test()->ana->id)]],
    'the invoice' => [ReceiptLock::TAKE, fn (): array => ReceiptLock::keysInOrder(test()->tenant->id, ['5f8e2a1c-3b4d-4e6f-9a7b-1c2d3e4f5a6b'])],
]);

it('takes the lock of the ticket', function (): void {
    LockProbe::hold(ReceiptLock::TAKE, ReceiptLock::keysInOrder($this->tenant->id, [hash_file('sha256', draftsFixture('photo.jpg')) ?: '']));

    expect(fn () => attachToDraft(photo: draftsFixture('photo.jpg')))->toThrow(fn (QueryException $timeout) => expect($timeout->getCode())->toBe('55P03'));
});
