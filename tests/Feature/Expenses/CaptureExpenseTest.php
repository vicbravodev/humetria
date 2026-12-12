<?php

declare(strict_types=1);

use App\Modules\Expenses\Actions\CaptureExpense;
use App\Modules\Expenses\Data\LineDraft;
use App\Modules\Expenses\Exceptions\AlreadySent;
use App\Modules\Expenses\Models\ExpenseCategory;
use App\Modules\Expenses\Models\ExpenseCenter;
use App\Modules\Expenses\Models\ExpenseDraft;
use App\Modules\Expenses\Models\ExpenseLine;
use App\Modules\Expenses\Models\ExpensePolicy;
use App\Modules\Expenses\Models\ExpensePolicyCap;
use App\Modules\Expenses\Models\ExpenseRequest;
use App\Modules\Expenses\Support\CfdiReader;
use App\Modules\Expenses\Support\PersonLock;
use App\Modules\Expenses\Support\ReceiptLock;
use App\Modules\Tenancy\Models\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Support\LockProbe;

mutates(CaptureExpense::class);

// What a person spent, kept in «Por enviar» before asking for it (plan «Por enviar», §3): with its receipt or without it,
// under the id the phone gave it, so a retry never keeps it twice.

beforeEach(fn () => draftsCompany());

afterEach(fn () => LockProbe::release());

/** A taxi of $350 Ana spent on Monday 16 November, with what else is given. */
function capturedTaxi(mixed ...$with): LineDraft
{
    return new LineDraft(...[
        'categoryId' => test()->taxi->id,
        'amountCents' => 350_00,
        'spentOn' => CarbonImmutable::parse('2026-11-16'),
        ...$with,
    ]);
}

function captureFor(LineDraft $draft, ?string $id = null, ?string $employeeId = null, bool $fromQueue = false): ExpenseDraft
{
    return resolve(CaptureExpense::class)->handle($id ?? (string) Str::uuid(), $employeeId ?? test()->ana->id, $draft, $fromQueue);
}

function receiptsDisk(): Illuminate\Contracts\Filesystem\Filesystem
{
    return Storage::disk('fake-expense_files');
}

it('keeps the photo of a ticket under the id it was given, touched now and not deductible, with its room taken', function (): void {
    $id = (string) Str::uuid();

    $draft = captureFor(capturedTaxi(photo: draftsFixture('photo.jpg'), description: '  Del aeropuerto  '), $id);

    expect($draft->wasRecentlyCreated)->toBeTrue()
        ->and($draft->fresh()?->only(['id', 'tenant_id', 'employee_id', 'category_id', 'amount_cents', 'description', 'overrun_reason', 'deductible', 'exceeds_policy', 'cfdi_uuid', 'xml_path', 'pdf_path']))->toBe([
            'id' => $id,
            'tenant_id' => $this->tenant->id,
            'employee_id' => $this->ana->id,
            'category_id' => $this->taxi->id,
            'amount_cents' => 350_00,
            'description' => 'Del aeropuerto',
            'overrun_reason' => null,
            'deductible' => false,
            'exceeds_policy' => false,
            'cfdi_uuid' => null,
            'xml_path' => null,
            'pdf_path' => null,
        ])
        ->and($draft->fresh()?->spent_on->toDateString())->toBe('2026-11-16')
        ->and($draft->fresh()?->touched_at->toIso8601String())->toBe(now()->toIso8601String())
        ->and($draft->receipt_sha256)->toBe(hash_file('sha256', draftsFixture('photo.jpg')))
        ->and($draft->photo_path)->toMatch("#^receipts/{$this->tenant->id}/[0-9a-f-]{36}\\.jpg$#")
        ->and(draftsRoomTaken())->toBe(receiptsDisk()->size($draft->photo_path ?? ''));
});

it('keeps a PDF without invoice as it came, its fingerprint the PDF\'s', function (): void {
    $draft = captureFor(capturedTaxi(pdf: draftsFixture('policy.pdf')));

    expect($draft->pdf_path)->toEndWith('.pdf')
        ->and(receiptsDisk()->get($draft->pdf_path ?? ''))->toBe(file_get_contents(draftsFixture('policy.pdf')))
        ->and($draft->receipt_sha256)->toBe(hash_file('sha256', draftsFixture('policy.pdf')));
});

it('keeps what was spent without its receipt yet, in the category the person chose', function (): void {
    $draft = captureFor(capturedTaxi(description: '   '));

    expect($draft->fresh()?->only(['category_id', 'description', 'receipt_sha256', 'xml_path', 'pdf_path', 'photo_path']))->toBe([
        'category_id' => $this->taxi->id,
        'description' => null,
        'receipt_sha256' => null,
        'xml_path' => null,
        'pdf_path' => null,
        'photo_path' => null,
    ])
        ->and(receiptsDisk()->allFiles())->toBe([]);
});

it('keeps a stamped CFDI to the company with its PDF as deductible, with what the invoice says, in the category it says', function (): void {
    $xml = expenseInvoice();

    $draft = captureFor(capturedTaxi(categoryId: '', xml: $xml, pdf: draftsFixture('policy.pdf'), amountCents: 10_403_20));

    expect($draft->fresh()?->only(['category_id', 'cfdi_uuid', 'issuer_rfc', 'issuer_name', 'receiver_rfc', 'cfdi_total_cents', 'deductible', 'receipt_sha256']))->toBe([
        'category_id' => $this->hotel->id,
        'cfdi_uuid' => '5f8e2a1c-3b4d-4e6f-9a7b-1c2d3e4f5a6b',
        'issuer_rfc' => 'AAA010101AAA',
        'issuer_name' => 'HOTEL DE PRUEBA',
        'receiver_rfc' => 'XAXX010101000',
        'cfdi_total_cents' => 10_403_20,
        'deductible' => true,
        'receipt_sha256' => null,
    ])
        ->and(receiptsDisk()->get($draft->xml_path ?? ''))->toBe(file_get_contents($xml))
        ->and($draft->pdf_path)->toEndWith('.pdf')
        ->and($draft->fresh()?->cfdi)->toEqual(CfdiReader::read((string) file_get_contents($xml))->breakdown?->toArray());
});

it('keeps the category the person chose over the one the invoice says', function (): void {
    expect(captureFor(capturedTaxi(xml: expenseInvoice()))->category_id)->toBe($this->taxi->id);
});

it('asks for the category when nothing says it: no invoice, or one no category of the company knows', function (?string $xml): void {
    // Two categories know no SAT key: neither is the one an invoice falls in.
    ExpenseCategory::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'Otros']);

    expect(draftsRefusal(fn () => captureFor(capturedTaxi(categoryId: '', xml: $xml, photo: $xml === null ? draftsFixture('photo.jpg') : null))))->toBe('category_missing')
        ->and(ExpenseDraft::query()->count())->toBe(0);
})->with([
    'without invoice' => [null],
    'of keys nobody knows' => [fn (): string => expenseInvoice(['90111800' => '84111506', '90101501' => '84111507'])],
]);

it('refuses what it cannot keep, and keeps nothing of it', function (LineDraft $draft, string $refusal): void {
    expect(draftsRefusal(fn () => captureFor($draft)))->toBe($refusal)
        ->and(ExpenseDraft::query()->count())->toBe(0)
        ->and(receiptsDisk()->allFiles())->toBe([])
        ->and(draftsRoomTaken())->toBe(0);
})->with([
    'no day' => [fn () => capturedTaxi(spentOn: null), 'spent_on_missing'],
    'tomorrow in Mexico City' => [fn () => capturedTaxi(spentOn: CarbonImmutable::parse('2026-11-19')), 'spent_on_future'],
    'nothing spent' => [fn () => capturedTaxi(amountCents: 0), 'amount_not_positive'],
    'an archived category' => [fn () => capturedTaxi(categoryId: ExpenseCategory::factory()->archived()->create(['tenant_id' => test()->tenant->id])->id), 'category_unavailable'],
    'an XML that is no invoice' => [fn () => capturedTaxi(xml: receiptWithBytes('<no-soy-factura/>')), 'invoice_unreadable'],
    'an invoice to another company' => [fn () => capturedTaxi(xml: expenseInvoice(['XAXX010101000' => 'BBB010101BBB'])), 'invoice_other_company'],
    'more than the invoice says' => [fn () => capturedTaxi(xml: expenseInvoice(), amountCents: 10_403_21), 'invoice_short'],
    'a photo that is no photo' => [fn () => capturedTaxi(photo: receiptWithBytes('no soy foto')), 'receipt_unreadable'],
    'a bad PDF beside the invoice' => [fn () => capturedTaxi(xml: expenseInvoice(), pdf: receiptWithBytes('texto plano')), 'receipt_unreadable'],
]);

it('takes today in Mexico City, and up to the total of the invoice', function (): void {
    $today = captureFor(capturedTaxi(spentOn: CarbonImmutable::parse('2026-11-18'), xml: expenseInvoice(), amountCents: 10_403_20));

    expect($today->spent_on->toDateString())->toBe('2026-11-18')->and($today->amount_cents)->toBe(10_403_20);
});

/** A file in the scratch dir with these bytes. */
function receiptWithBytes(string $bytes): string
{
    $path = (string) tempnam(sys_get_temp_dir(), 'receipt');
    file_put_contents($path, $bytes);

    return $path;
}

it('refuses a receipt heavier than its limit', function (): void {
    config(['expenses.max_photo_kb' => 0]);

    expect(draftsRefusal(fn () => captureFor(capturedTaxi(photo: draftsFixture('photo.jpg')))))->toBe('receipt_too_large')
        ->and(receiptsDisk()->allFiles())->toBe([]);
});

it('refuses an invoice the company already holds, saying where without saying whose', function (Closure $holds, string $refusal): void {
    $holds();
    $before = ExpenseDraft::query()->count();

    expect(draftsRefusal(fn () => captureFor(capturedTaxi(xml: expenseInvoice()))))->toBe($refusal)
        ->and(ExpenseDraft::query()->count())->toBe($before)
        ->and(receiptsDisk()->allFiles())->toBe([]);
})->with([
    'in a line' => [fn () => ExpenseLine::factory()->invoiced('5F8E2A1C-3B4D-4E6F-9A7B-1C2D3E4F5A6B')->create(['tenant_id' => test()->tenant->id, 'request_id' => ExpenseRequest::factory()->reimbursement()->create(['tenant_id' => test()->tenant->id])->id, 'category_id' => test()->taxi->id]), 'invoice_used'],
    'in an expense she keeps' => [fn () => ExpenseDraft::factory()->invoiced('5f8e2a1c-3b4d-4e6f-9a7b-1c2d3e4f5a6b')->create(['tenant_id' => test()->tenant->id, 'employee_id' => test()->ana->id, 'category_id' => test()->taxi->id]), 'invoice_pending'],
    'in an expense someone else keeps' => [fn () => ExpenseDraft::factory()->invoiced('5f8e2a1c-3b4d-4e6f-9a7b-1c2d3e4f5a6b')->create(['tenant_id' => test()->tenant->id, 'category_id' => test()->taxi->id]), 'invoice_held'],
]);

it('refuses a ticket the company already holds, in a line or kept by anyone', function (bool $line): void {
    $fingerprint = hash_file('sha256', draftsFixture('photo.jpg'));
    $line
        ? ExpenseLine::factory()->actual()->create(['tenant_id' => $this->tenant->id, 'request_id' => ExpenseRequest::factory()->reimbursement()->create(['tenant_id' => $this->tenant->id])->id, 'category_id' => $this->taxi->id, 'photo_path' => 'receipts/x.jpg', 'receipt_sha256' => $fingerprint])
        : ExpenseDraft::factory()->ticket($fingerprint)->create(['tenant_id' => $this->tenant->id, 'category_id' => $this->taxi->id]);

    expect(draftsRefusal(fn () => captureFor(capturedTaxi(photo: draftsFixture('photo.jpg')))))->toBe('receipt_used')
        ->and(receiptsDisk()->allFiles())->toBe([])
        ->and(draftsRoomTaken())->toBe(0);
})->with(['in a line' => true, 'kept by someone' => false]);

it('keeps nothing when the person\'s work center has Gastos off: it is frozen', function (): void {
    ExpenseCenter::query()->delete();

    expect(draftsRefusal(fn () => captureFor(capturedTaxi(photo: draftsFixture('photo.jpg')))))->toBe('center_disabled')
        ->and(ExpenseDraft::query()->count())->toBe(0)
        ->and(receiptsDisk()->allFiles())->toBe([]);
});

it('marks what goes past the cap of its category, never what reaches it', function (int $amount, bool $exceeds): void {
    $policy = ExpensePolicy::factory()->create(['tenant_id' => $this->tenant->id]);
    ExpensePolicyCap::factory()->create(['tenant_id' => $this->tenant->id, 'policy_id' => $policy->id, 'category_id' => $this->taxi->id, 'max_cents' => 300_00]);

    expect(captureFor(capturedTaxi(amountCents: $amount))->exceeds_policy)->toBe($exceeds);
})->with([
    'at the cap' => [300_00, false],
    'a cent above' => [300_01, true],
]);

it('marks a ticket past the cap without invoice of one receipt or of a whole request, but no invoice, nor what has no receipt yet', function (?string $receipt, bool $exceeds): void {
    ExpensePolicy::factory()->create(['tenant_id' => $this->tenant->id, 'no_invoice_cap_cents' => 300_00, 'no_invoice_request_cap_cents' => 200_00]);

    $draft = captureFor(capturedTaxi(amountCents: 300_00, photo: $receipt === 'photo' ? draftsFixture('photo.jpg') : null, xml: $receipt === 'invoice' ? expenseInvoice() : null));

    expect($draft->exceeds_policy)->toBe($exceeds);
})->with([
    'a ticket' => ['photo', true],
    'an invoice' => ['invoice', false],
    'no receipt yet' => [null, false],
]);

it('keeps why it went past the policy, as the person wrote it, and nothing for a blank one', function (?string $reason, ?string $kept): void {
    expect(captureFor(capturedTaxi(overrunReason: $reason))->fresh()?->overrun_reason)->toBe($kept);
})->with([
    'written' => ['  Llovía y no había otro  ', 'Llovía y no había otro'],
    'blank' => ['   ', null],
]);

it('gives back what it kept under the same id, keeping nothing twice, even with the same ticket', function (): void {
    $id = (string) Str::uuid();
    $first = captureFor(capturedTaxi(photo: draftsFixture('photo.jpg')), $id);
    $room = draftsRoomTaken();
    Log::spy();

    $again = captureFor(capturedTaxi(photo: draftsFixture('photo.jpg'), amountCents: 999_00), $id);

    expect($again->wasRecentlyCreated)->toBeFalse()
        ->and($again->is($first))->toBeTrue()
        ->and($again->amount_cents)->toBe(350_00)
        ->and(ExpenseDraft::query()->count())->toBe(1)
        ->and(receiptsDisk()->allFiles())->toHaveCount(1)
        ->and(draftsRoomTaken())->toBe($room);
    Log::shouldNotHaveReceived('info');
});

it('says an expense of the same id was already sent, with its request, and keeps nothing', function (): void {
    $request = ExpenseRequest::factory()->reimbursement()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id]);
    $line = ExpenseLine::factory()->actual()->create(['tenant_id' => $this->tenant->id, 'request_id' => $request->id, 'category_id' => $this->taxi->id]);

    expect(fn () => captureFor(capturedTaxi(photo: draftsFixture('photo.jpg')), $line->id))
        ->toThrow(fn (AlreadySent $sent) => expect($sent->requestId)->toBe($request->id))
        ->and(ExpenseDraft::query()->count())->toBe(0)
        ->and(receiptsDisk()->allFiles())->toBe([]);
});

it('never reaches an id of someone else\'s, of this company or another', function (string $id): void {
    expect(fn () => captureFor(capturedTaxi(), $id))->toThrow(ModelNotFoundException::class)
        ->and(ExpenseDraft::query()->where('employee_id', $this->ana->id)->count())->toBe(0);
})->with([
    'an expense a colleague keeps' => [fn () => ExpenseDraft::factory()->create(['tenant_id' => test()->tenant->id, 'category_id' => test()->taxi->id])->id],
    'an expense kept in another company' => [fn () => ExpenseDraft::factory()->create()->id],
    'a line of a colleague' => [fn () => ExpenseLine::factory()->actual()->create(['tenant_id' => test()->tenant->id, 'request_id' => ExpenseRequest::factory()->reimbursement()->create(['tenant_id' => test()->tenant->id])->id, 'category_id' => test()->taxi->id])->id],
    'a line of another company' => [fn () => ExpenseLine::factory()->actual()->create()->id],
]);

it('never reaches an id another company took between its check and its save', function (): void {
    $id = (string) Str::uuid();
    $other = Tenant::factory()->create();
    ExpenseDraft::creating(function () use ($id, $other): void {
        ExpenseDraft::withoutEvents(fn () => ExpenseDraft::factory()->create(['id' => $id, 'tenant_id' => $other->id]));
    });

    expect(fn () => captureFor(capturedTaxi(photo: draftsFixture('photo.jpg')), $id))->toThrow(ModelNotFoundException::class)
        ->and(receiptsDisk()->allFiles())->toBe([])
        ->and(draftsRoomTaken())->toBe(0);
});

it('lets any other violation through, keeping nothing', function (): void {
    ExpenseDraft::creating(function (ExpenseDraft $draft): void {
        ExpenseDraft::withoutEvents(fn () => ExpenseDraft::factory()->ticket((string) $draft->receipt_sha256)->create(['tenant_id' => $draft->tenant_id]));
    });

    expect(fn () => captureFor(capturedTaxi(photo: draftsFixture('photo.jpg'))))
        ->toThrow(fn (UniqueConstraintViolationException $violation) => expect($violation->index)->toBe('expense_drafts_receipt_once'))
        ->and(receiptsDisk()->allFiles())->toBe([]);
});

it('keeps up to 50 expenses of a person, never one more, whatever others keep', function (int $kept, ?string $refusal): void {
    ExpenseDraft::factory()->count($kept)->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'category_id' => $this->taxi->id]);
    ExpenseDraft::factory()->count(2)->create(['tenant_id' => $this->tenant->id, 'category_id' => $this->taxi->id]);

    expect(draftsRefusal(fn () => captureFor(capturedTaxi(photo: draftsFixture('photo.jpg')))))->toBe($refusal)
        ->and(receiptsDisk()->allFiles())->toHaveCount($refusal === null ? 1 : 0);
})->with([
    'the 50th' => [49, null],
    'the 51st' => [50, 'too_many_drafts'],
]);

it('logs what it kept by ids, never the description, why it went past or the file', function (): void {
    Log::spy();

    $draft = captureFor(capturedTaxi(photo: draftsFixture('photo.jpg'), description: 'Consulta con mi oncólogo', overrunReason: 'Urgencia'));

    Log::shouldHaveReceived('info')->once()->with('expenses.draft_captured', ['draft_id' => $draft->id, 'employee_id' => $this->ana->id, 'has_receipt' => true, 'exceeds_policy' => false, 'from_queue' => false]);
});

it('logs that it came from the phone\'s queue «Por subir», kept there while there was no signal', function (): void {
    Log::spy();

    $draft = captureFor(capturedTaxi(), fromQueue: true);

    Log::shouldHaveReceived('info')->once()->with('expenses.draft_captured', ['draft_id' => $draft->id, 'employee_id' => $this->ana->id, 'has_receipt' => false, 'exceeds_policy' => false, 'from_queue' => true]);
});

it('takes the lock of the person, then of the invoice, before it checks anything', function (string $lock, array $bindings): void {
    LockProbe::hold($lock, $bindings);

    expect(fn () => captureFor(capturedTaxi(xml: expenseInvoice())))->toThrow(fn (QueryException $timeout) => expect($timeout->getCode())->toBe('55P03'));
})->with([
    'the person' => [PersonLock::TAKE, fn (): array => [PersonLock::key(test()->ana->id)]],
    'the invoice' => [ReceiptLock::TAKE, fn (): array => ReceiptLock::keysInOrder(test()->tenant->id, ['5F8E2A1C-3B4D-4E6F-9A7B-1C2D3E4F5A6B'])],
]);

it('takes the lock of the ticket', function (): void {
    LockProbe::hold(ReceiptLock::TAKE, ReceiptLock::keysInOrder($this->tenant->id, [hash_file('sha256', draftsFixture('photo.jpg'))]));

    expect(fn () => captureFor(capturedTaxi(photo: draftsFixture('photo.jpg'))))->toThrow(fn (QueryException $timeout) => expect($timeout->getCode())->toBe('55P03'));
});

it('keeps the room of nothing it failed to keep', function (): void {
    ExpenseDraft::creating(fn () => throw new RuntimeException('database down'));

    expect(fn () => captureFor(capturedTaxi(photo: draftsFixture('photo.jpg'))))->toThrow(RuntimeException::class, 'database down')
        ->and(receiptsDisk()->allFiles())->toBe([])
        ->and(draftsRoomTaken())->toBe(0)
        ->and(DB::transactionLevel())->toBe(1);
});
