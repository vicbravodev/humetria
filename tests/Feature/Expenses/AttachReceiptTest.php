<?php

declare(strict_types=1);

use App\Modules\Billing\Models\UsageCounter;
use App\Modules\Expenses\Actions\AttachReceipt;
use App\Modules\Expenses\Actions\CancelRequest;
use App\Modules\Expenses\Actions\DecideAsManager;
use App\Modules\Expenses\Data\Decider;
use App\Modules\Expenses\Enums\LineStatus;
use App\Modules\Expenses\Enums\RequestStatus;
use App\Modules\Expenses\Enums\SatStatus;
use App\Modules\Expenses\Exceptions\RequestRefused;
use App\Modules\Expenses\Jobs\ExpenseToAccounting;
use App\Modules\Expenses\Jobs\VerifyCfdi;
use App\Modules\Expenses\Models\ExpenseCategory;
use App\Modules\Expenses\Models\ExpenseLine;
use App\Modules\Expenses\Models\ExpensePolicy;
use App\Modules\Expenses\Models\ExpensePolicyCap;
use App\Modules\Expenses\Models\ExpenseRequest;
use App\Modules\Expenses\Support\CfdiReader;
use App\Modules\Expenses\Support\ReceiptFiles;
use App\Modules\Expenses\Support\ReceiptIntake;
use App\Modules\Expenses\Support\ReceiptLock;
use App\Modules\Expenses\Support\RequestLock;
use App\Modules\Organization\Models\Employee;
use App\Modules\Tenancy\Enums\TenantRole;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\Support\LockProbe;

mutates(AttachReceipt::class, ReceiptFiles::class, ReceiptIntake::class);

afterEach(fn () => LockProbe::release());

// A receipt without an invoice (diseño §5.3): a photo or a PDF, never deductible, marked above the no-invoice cap of the
// person's policy and never refused for it. The content decides what a file is, never its name.

beforeEach(function (): void {
    $this->travelTo('2026-11-18 18:00:00');
    config(['filesystems.expense_files' => 'fake-expense_files']);
    Storage::fake('fake-expense_files');
    config(['billing.versions.v2.plans.cumplimiento.quotas.storage_bytes' => 100_000_000]);
    [, $account] = paidCompany();
    $this->tenant = planFor($account);
    workIn($this->tenant);
    $this->ana = Employee::factory()->create(['tenant_id' => $this->tenant->id]);
    $this->taxi = ExpenseCategory::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'Taxis']);
    $request = ExpenseRequest::factory()->reimbursement()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id]);
    $this->line = ExpenseLine::factory()->actual()->create(['tenant_id' => $this->tenant->id, 'request_id' => $request->id, 'category_id' => $this->taxi->id, 'amount_cents' => 350_00]);
    $this->used = fn (): int => (int) UsageCounter::query()->where('tenant_id', $this->tenant->id)->where('meter', 'storage_bytes')->sum('used');
});

function receiptFixture(string $name): string
{
    return __DIR__.'/../../Fixtures/'.$name;
}

/** A file in the scratch dir of the test with these bytes. */
function receiptWith(string $bytes): string
{
    $path = tempnam(sys_get_temp_dir(), 'receipt');
    file_put_contents($path, $bytes);

    return $path;
}

function attachRefusal(Closure $attach): ?string
{
    try {
        $attach();
    } catch (RequestRefused $refused) {
        return $refused->reason;
    }

    return null;
}

function receiptDisk(): Illuminate\Contracts\Filesystem\Filesystem
{
    return Storage::disk('fake-expense_files');
}

it('keeps the photo of a ticket re-encoded, without what the camera wrote, as a line that is not deductible', function (): void {
    $line = resolve(AttachReceipt::class)->handle($this->line->id, null, null, receiptFixture('photo-with-gps.jpg'));

    expect($line->photo_path)->toMatch("#^receipts/{$this->tenant->id}/[0-9a-f-]{36}\\.jpg$#")
        ->and($line->pdf_path)->toBeNull()
        ->and($line->deductible)->toBeFalse()
        ->and($line->status)->toBe(LineStatus::Pending)
        ->and($line->fresh()?->photo_path)->toBe($line->photo_path)
        ->and(@exif_read_data('data://image/jpeg;base64,'.base64_encode((string) receiptDisk()->get($line->photo_path ?? ''))))->not->toHaveKey('GPSLatitude')
        ->and(($this->used)())->toBe(receiptDisk()->size($line->photo_path ?? ''));
});

it('keeps a PNG as a PNG and a PDF as it came', function (): void {
    $line = resolve(AttachReceipt::class)->handle($this->line->id, null, receiptFixture('policy.pdf'), receiptFixture('photo.png'));

    expect($line->pdf_path)->toEndWith('.pdf')->and($line->photo_path)->toEndWith('.png')
        ->and(receiptDisk()->get($line->pdf_path ?? ''))->toBe(file_get_contents(receiptFixture('policy.pdf')))
        ->and(receiptDisk()->allFiles())->toHaveCount(2);
});

it('asks for a photo or a PDF when there is no invoice', function (): void {
    expect(attachRefusal(fn () => resolve(AttachReceipt::class)->handle($this->line->id, null, null, null)))->toBe('receipt_missing');
});

it('refuses what is not what it says, and keeps none of what it was sent', function (?string $pdf, ?string $photo): void {
    expect(attachRefusal(fn () => resolve(AttachReceipt::class)->handle($this->line->id, null, $pdf, $photo)))->toBe('receipt_unreadable')
        ->and(receiptDisk()->allFiles())->toBe([])
        ->and(($this->used)())->toBe(0)
        ->and($this->line->fresh()?->only(['pdf_path', 'photo_path']))->toBe(['pdf_path' => null, 'photo_path' => null]);
})->with([
    'a text named .pdf' => [fn () => receiptWith('texto plano'), null],
    'an image as the PDF' => [fn () => receiptFixture('photo.png'), null],
    'a PDF as the photo' => [null, fn () => receiptFixture('policy.pdf')],
    'a GIF' => [null, fn () => receiptWith(base64_decode('R0lGODlhAQABAAAAACw=', true) ?: '')],
    'an image that unpacks to more than 25 megapixels' => [null, fn () => receiptWith(substr_replace((string) file_get_contents(receiptFixture('photo.png')), pack('NN', 5001, 5000), 16, 8))],
    'a good PDF and a bad photo' => [fn () => receiptFixture('policy.pdf'), fn () => receiptWith('no soy foto')],
]);

it('takes a photo of up to 25 megapixels, never one pixel more', function (int $width, int $height, ?string $refusal): void {
    $image = imagecreate($width, $height);
    imagecolorallocate($image, 255, 255, 255);
    $photo = (string) tempnam(sys_get_temp_dir(), 'receipt');
    imagepng($image, $photo, 9);

    expect(attachRefusal(fn () => resolve(AttachReceipt::class)->handle($this->line->id, null, null, $photo)))->toBe($refusal);
})->with([
    '5000 × 5000, exactly 25,000,000' => [5000, 5000, null],
    '4901 × 5101, one pixel more' => [4901, 5101, 'receipt_unreadable'],
]);

it('refuses a receipt whose upload it cannot read, and keeps nothing', function (?string $xml, ?string $pdf, ?string $photo): void {
    invoicedCompany();

    expect(attachRefusal(fn () => resolve(AttachReceipt::class)->handle($this->line->id, $xml, $pdf, $photo)))->toBe('receipt_unreadable')
        ->and(receiptDisk()->allFiles())->toBe([])
        ->and(($this->used)())->toBe(0);
})->with([
    'the invoice' => [sys_get_temp_dir().'/gone-receipt.xml', null, null],
    'the PDF' => [null, sys_get_temp_dir().'/gone-receipt.pdf', null],
    'the photo' => [null, null, sys_get_temp_dir().'/gone-receipt.jpg'],
]);

it('refuses a receipt heavier than its limit, a photo once re-encoded', function (string $key, ?string $pdf, ?string $photo): void {
    // The fixtures weigh under 1 KB: only a limit of zero is lighter than them.
    config(["expenses.{$key}" => 0]);

    expect(attachRefusal(fn () => resolve(AttachReceipt::class)->handle($this->line->id, null, $pdf, $photo)))->toBe('receipt_too_large')
        ->and(receiptDisk()->allFiles())->toBe([]);
})->with([
    'a PDF' => ['max_document_kb', receiptFixture('policy.pdf'), null],
    'a photo' => ['max_photo_kb', null, receiptFixture('photo-with-gps.jpg')],
]);

it('marks a line above the no-invoice cap of the person, never at it, and still keeps it', function (int $amount, bool $exceeds): void {
    ExpensePolicy::factory()->create(['tenant_id' => $this->tenant->id, 'no_invoice_cap_cents' => 300_00]);
    $this->line->forceFill(['amount_cents' => $amount])->save();

    $line = resolve(AttachReceipt::class)->handle($this->line->id, null, null, receiptFixture('photo.jpg'));

    expect($line->exceeds_policy)->toBe($exceeds)->and($line->photo_path)->not->toBeNull();
})->with([
    'at the cap' => [300_00, false],
    'a cent above' => [300_01, true],
]);

// C-17: the policy may also cap what a request adds up without invoice; the line that takes it past is marked, never refused.
it('marks the line without invoice that takes its request past the cap without invoice per request, never one at it', function (int $amount, bool $exceeds): void {
    ExpensePolicy::factory()->create(['tenant_id' => $this->tenant->id, 'no_invoice_cap_cents' => 1_000_00, 'no_invoice_request_cap_cents' => 500_00]);
    $in = ['tenant_id' => $this->tenant->id, 'request_id' => $this->line->request_id, 'category_id' => $this->taxi->id];
    // Counted: what the request already has without invoice. Not counted: an invoice, a receipt rejected, a line voided, another request.
    ExpenseLine::factory()->actual()->create([...$in, 'amount_cents' => 300_00, 'photo_path' => 'receipts/taxi.jpg', 'spent_on' => '2026-11-09']);
    ExpenseLine::factory()->invoiced('7a1b2c3d-4e5f-4a6b-8c7d-9e0f1a2b3c4d')->create([...$in, 'amount_cents' => 900_00]);
    ExpenseLine::factory()->actual()->create([...$in, 'amount_cents' => 900_00, 'photo_path' => 'receipts/x.jpg', 'status' => LineStatus::Rejected, 'rejection_reason' => 'No se lee.']);
    ExpenseLine::factory()->actual()->create([...$in, 'amount_cents' => 900_00, 'photo_path' => 'receipts/y.jpg', 'voided_at' => now()]);
    ExpenseLine::factory()->actual()->create(['tenant_id' => $this->tenant->id, 'category_id' => $this->taxi->id, 'amount_cents' => 900_00, 'photo_path' => 'receipts/z.jpg']);
    $this->line->forceFill(['amount_cents' => $amount])->save();

    expect(resolve(AttachReceipt::class)->handle($this->line->id, null, null, receiptFixture('photo.jpg'))->exceeds_policy)->toBe($exceeds);
})->with([
    'reaching the cap' => [200_00, false],
    'a cent past it' => [200_01, true],
]);

it('counts against the cap without invoice per request only what goes before the line, in the order spent_on, created_at, id', function (string $day, bool $exceeds): void {
    ExpensePolicy::factory()->create(['tenant_id' => $this->tenant->id, 'no_invoice_request_cap_cents' => 500_00]);
    ExpenseLine::factory()->actual()->create(['tenant_id' => $this->tenant->id, 'request_id' => $this->line->request_id, 'category_id' => $this->taxi->id, 'amount_cents' => 300_00, 'photo_path' => 'receipts/taxi.jpg', 'spent_on' => $day]);

    expect(resolve(AttachReceipt::class)->handle($this->line->id, null, null, receiptFixture('photo.jpg'))->exceeds_policy)->toBe($exceeds);
})->with([
    'a ticket of the day before' => ['2026-11-09', true],
    'a ticket of the day after' => ['2026-11-11', false],
]);

it('never counts what still waits for its receipt against the cap without invoice per request', function (): void {
    ExpensePolicy::factory()->create(['tenant_id' => $this->tenant->id, 'no_invoice_request_cap_cents' => 500_00]);
    ExpenseLine::factory()->actual()->create(['tenant_id' => $this->tenant->id, 'request_id' => $this->line->request_id, 'category_id' => $this->taxi->id, 'amount_cents' => 900_00, 'spent_on' => '2026-11-01']);

    expect(resolve(AttachReceipt::class)->handle($this->line->id, null, null, receiptFixture('photo.jpg'))->exceeds_policy)->toBeFalse();
});

it('never counts an invoice against the cap without invoice per request', function (): void {
    invoicedCompany();
    ExpensePolicy::factory()->create(['tenant_id' => $this->tenant->id, 'no_invoice_request_cap_cents' => 100_00]);
    ExpenseLine::factory()->actual()->create(['tenant_id' => $this->tenant->id, 'request_id' => $this->line->request_id, 'category_id' => $this->taxi->id, 'amount_cents' => 300_00, 'photo_path' => 'receipts/taxi.jpg']);

    expect(resolve(AttachReceipt::class)->handle($this->line->id, expenseInvoice(), null, null)->exceeds_policy)->toBeFalse();
});

it('keeps the mark of a line above the cap of its category', function (): void {
    ExpensePolicyCap::factory()->create(['tenant_id' => $this->tenant->id, 'policy_id' => ExpensePolicy::factory()->create(['tenant_id' => $this->tenant->id])->id, 'category_id' => $this->taxi->id, 'max_cents' => 300_00]);

    expect(resolve(AttachReceipt::class)->handle($this->line->id, null, null, receiptFixture('photo.jpg'))->exceeds_policy)->toBeTrue();
});

// The mark is worked out again with each receipt, never added to the one it had (plan «Por enviar», §3).
it('takes the mark off a line within its policy, whatever it had, and off a ticket once its invoice comes', function (): void {
    invoicedCompany();
    ExpensePolicy::factory()->create(['tenant_id' => $this->tenant->id, 'no_invoice_cap_cents' => 300_00]);
    $this->line->forceFill(['exceeds_policy' => true])->save();

    expect(resolve(AttachReceipt::class)->handle($this->line->id, null, null, receiptFixture('photo.jpg'))->exceeds_policy)->toBeTrue()
        ->and(resolve(AttachReceipt::class)->handle($this->line->id, expenseInvoice(), null, null)->exceeds_policy)->toBeFalse();
});

/** Ana works for XAXX010101000, the receiver of the CFDI of the hotel. */
function invoicedCompany(): void
{
    test()->tenant->forceFill(['rfc' => 'XAXX010101000'])->save();
}

function invoiceRefusal(Closure $attach): ?string
{
    try {
        $attach();
    } catch (RequestRefused $refused) {
        return $refused->reason === 'invoice_unreadable' ? $refused->getPrevious()?->getMessage() : $refused->reason;
    }

    return null;
}

it('keeps a stamped CFDI to the company with its PDF as a deductible line, with what the invoice says, for the SAT to confirm', function (): void {
    invoicedCompany();
    $xml = expenseInvoice();

    $line = resolve(AttachReceipt::class)->handle($this->line->id, $xml, receiptFixture('policy.pdf'), null);

    expect($line->fresh()?->only(['cfdi_uuid', 'issuer_rfc', 'issuer_name', 'receiver_rfc', 'cfdi_total_cents', 'deductible']))->toBe([
        'cfdi_uuid' => '5f8e2a1c-3b4d-4e6f-9a7b-1c2d3e4f5a6b', // a uuid column: Postgres gives it back in lowercase
        'issuer_rfc' => 'AAA010101AAA',
        'issuer_name' => 'HOTEL DE PRUEBA',
        'receiver_rfc' => 'XAXX010101000',
        'cfdi_total_cents' => 10_403_20,
        'deductible' => true,
    ])
        ->and($line->sat_status)->toBeNull() // the SAT is switched off here: «no consultado»
        ->and($line->status)->toBe(LineStatus::Pending)
        ->and($line->xml_path)->toMatch("#^receipts/{$this->tenant->id}/[0-9a-f-]{36}\\.xml$#")
        ->and(receiptDisk()->get($line->xml_path ?? ''))->toBe(file_get_contents($xml))
        ->and($line->pdf_path)->toEndWith('.pdf')
        ->and(($this->used)())->toBe(receiptDisk()->size($line->xml_path ?? '') + receiptDisk()->size($line->pdf_path ?? ''));
});

it('keeps everything the invoice says of its taxes, its payment and its concepts with the line', function (): void {
    invoicedCompany();
    $xml = expenseInvoice();

    $line = resolve(AttachReceipt::class)->handle($this->line->id, $xml, null, null)->fresh();

    // Postgres gives jsonb back with its keys in its own order: what counts is what each says.
    expect($line?->breakdown())->toEqual(CfdiReader::read((string) file_get_contents($xml))->breakdown)
        ->and($line?->cfdi['transferredCents'] ?? null)->toBe(1434_92)
        ->and($line?->cfdi['paymentForm'] ?? null)->toBe('04');
});

it('keeps nothing of the taxes of an invoice replaced by a photo, and those of the new one when it is another invoice', function (): void {
    invoicedCompany();
    ExpenseRequest::query()->whereKey($this->line->request_id)->update(['status' => 'in_review', 'approver_employee_id' => null]);
    $reject = fn (ExpenseLine $line) => $line->forceFill(['status' => LineStatus::Rejected, 'rejection_reason' => 'Otra.'])->save();
    $reject(resolve(AttachReceipt::class)->handle($this->line->id, expenseInvoice(), null, null));

    $photo = resolve(AttachReceipt::class)->replace($this->line->id, $this->ana->id, null, null, receiptFixture('photo.jpg'))->fresh();
    $reject($photo ?? $this->line);
    $other = resolve(AttachReceipt::class)->replace($this->line->id, $this->ana->id, expenseInvoice(['FormaPago="04"' => 'FormaPago="01"', '5f8e2a1c' => '6f8e2a1c']), null, null)->fresh();

    expect($photo?->cfdi)->toBeNull()
        ->and($other?->cfdi['paymentForm'] ?? null)->toBe('01');
});

it('takes the CFDI alone, without its PDF', function (): void {
    invoicedCompany();

    $line = resolve(AttachReceipt::class)->handle($this->line->id, expenseInvoice(), null, null);

    expect($line->deductible)->toBeTrue()->and($line->pdf_path)->toBeNull()->and(receiptDisk()->allFiles())->toHaveCount(1);
});

it('does not mark an invoiced line for the no-invoice cap, and keeps the mark of its category', function (bool $categoryMark): void {
    invoicedCompany();
    $policy = ExpensePolicy::factory()->create(['tenant_id' => $this->tenant->id, 'no_invoice_cap_cents' => 100_00]);
    ExpensePolicyCap::factory()->create(['tenant_id' => $this->tenant->id, 'policy_id' => $policy->id, 'category_id' => $this->taxi->id, 'max_cents' => $categoryMark ? 349_99 : 350_00]);

    expect(resolve(AttachReceipt::class)->handle($this->line->id, expenseInvoice(), null, null)->exceeds_policy)->toBe($categoryMark);
})->with(['under the cap of its category' => false, 'above it' => true]);

it('refuses an invoice to another company, and keeps nothing', function (): void {
    invoicedCompany();

    expect(invoiceRefusal(fn () => resolve(AttachReceipt::class)->handle($this->line->id, expenseInvoice(['XAXX010101000' => 'BBB010101BBB']), receiptFixture('policy.pdf'), null)))->toBe('invoice_other_company')
        ->and(receiptDisk()->allFiles())->toBe([])
        ->and($this->line->fresh()?->cfdi_uuid)->toBeNull();
});

it('takes the RFC of the person\'s work center as the company\'s', function (): void {
    // The tenant's RFC is a random one of the factory: never the receiver of the fixture.
    expect(invoiceRefusal(fn () => resolve(AttachReceipt::class)->handle($this->line->id, expenseInvoice(), null, null)))->toBe('invoice_other_company');
});

it('refuses an invoice another line of the company already used, and keeps nothing', function (): void {
    invoicedCompany();
    ExpenseLine::factory()->invoiced('5F8E2A1C-3B4D-4E6F-9A7B-1C2D3E4F5A6B')->create(['tenant_id' => $this->tenant->id, 'request_id' => $this->line->request_id, 'category_id' => $this->taxi->id]);

    expect(invoiceRefusal(fn () => resolve(AttachReceipt::class)->handle($this->line->id, expenseInvoice(), receiptFixture('policy.pdf'), null)))->toBe('invoice_used')
        ->and(receiptDisk()->allFiles())->toBe([]);
});

it('takes again an invoice of a request rejected whole or cancelled: its lines no longer hold it', function (Closure $close): void {
    invoicedCompany();
    Queue::fake();
    $boss = Employee::factory()->create(['tenant_id' => $this->tenant->id]);
    $other = ExpenseRequest::factory()->reimbursement()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'approver_employee_id' => $boss->id]);
    $held = ExpenseLine::factory()->invoiced('5F8E2A1C-3B4D-4E6F-9A7B-1C2D3E4F5A6B')->create(['tenant_id' => $this->tenant->id, 'request_id' => $other->id, 'category_id' => $this->taxi->id]);

    $close($other, $held, $boss);

    expect($held->fresh()?->voided_at?->toIso8601String())->toBe(now()->toIso8601String())
        ->and(resolve(AttachReceipt::class)->handle($this->line->id, expenseInvoice(), null, null)->fresh()?->cfdi_uuid)->toBe('5f8e2a1c-3b4d-4e6f-9a7b-1c2d3e4f5a6b');
})->with([
    'rejected by its manager' => [fn (ExpenseRequest $request, ExpenseLine $line, Employee $boss) => resolve(DecideAsManager::class)->handle($request->id, false, Decider::manager($boss->id), 'No corresponde a un viaje.')],
    'cancelled by the person' => [function (ExpenseRequest $request, ExpenseLine $line): void {
        $request->forceFill(['status' => RequestStatus::InReview, 'approver_employee_id' => null])->save();
        $line->forceFill(['status' => LineStatus::Rejected, 'rejection_reason' => 'No es de este viaje.'])->save();
        resolve(CancelRequest::class)->handle($request->id, Decider::requester(test()->ana->id));
    }],
]);

it('takes an invoice another company used: the UUID is unique within each company', function (): void {
    invoicedCompany();
    ExpenseLine::factory()->invoiced('5F8E2A1C-3B4D-4E6F-9A7B-1C2D3E4F5A6B')->create();

    expect(resolve(AttachReceipt::class)->handle($this->line->id, expenseInvoice(), null, null)->deductible)->toBeTrue();
});

it('refuses an invoice used by another line between its check and its save, and the database still answers', function (): void {
    invoicedCompany();
    $raced = false;
    ExpenseLine::saving(function (ExpenseLine $line) use (&$raced): void {
        if ($raced || $line->cfdi_uuid === null) {
            return;
        }

        $raced = true;
        ExpenseLine::withoutEvents(fn () => ExpenseLine::factory()->invoiced((string) $line->cfdi_uuid)->create(['tenant_id' => $line->tenant_id, 'request_id' => $line->request_id, 'category_id' => $line->category_id]));
    });

    expect(invoiceRefusal(fn () => resolve(AttachReceipt::class)->handle($this->line->id, expenseInvoice(), receiptFixture('policy.pdf'), null)))->toBe('invoice_used')
        ->and($raced)->toBeTrue()
        ->and($this->line->fresh()?->cfdi_uuid)->toBeNull()
        ->and(receiptDisk()->allFiles())->toBe([])
        ->and(($this->used)())->toBe(0);
});

it('takes a line up to the total of its invoice, never above it', function (int $amount, ?string $refusal): void {
    invoicedCompany();
    $this->line->forceFill(['amount_cents' => $amount])->save();

    expect(invoiceRefusal(fn () => resolve(AttachReceipt::class)->handle($this->line->id, expenseInvoice(), null, null)))->toBe($refusal)
        ->and(receiptDisk()->allFiles())->toHaveCount($refusal === null ? 1 : 0);
})->with([
    'the total' => [10_403_20, null],
    'a cent above' => [10_403_21, 'invoice_short'],
]);

it('says why an XML is not an invoice it can take, and keeps nothing', function (Closure $xml, string $message): void {
    invoicedCompany();

    expect(invoiceRefusal(fn () => resolve(AttachReceipt::class)->handle($this->line->id, $xml(), receiptFixture('policy.pdf'), null)))->toBe($message)
        ->and(receiptDisk()->allFiles())->toBe([]);
})->with([
    'in dollars' => [fn (): string => expenseInvoice(['Moneda="MXN"' => 'Moneda="USD"']), 'La factura debe estar en pesos (MXN).'],
    'of egreso' => [fn (): string => receiptFixture('expenses/cfdi40-egreso.xml'), 'La factura debe ser de ingreso.'],
    'without its stamp' => [fn (): string => receiptFixture('expenses/cfdi40-unstamped.xml'), 'La factura no está timbrada.'],
    'with a DOCTYPE' => [fn (): string => receiptFixture('expenses/cfdi40-doctype.xml'), 'El archivo no es un CFDI válido.'],
    'a PDF as the XML' => [fn (): string => receiptFixture('policy.pdf'), 'El archivo no es un CFDI válido.'],
]);

it('refuses a PDF beside the invoice that is not one, and keeps neither', function (): void {
    invoicedCompany();

    expect(invoiceRefusal(fn () => resolve(AttachReceipt::class)->handle($this->line->id, expenseInvoice(), receiptWith('texto plano'), null)))->toBe('receipt_unreadable')
        ->and(receiptDisk()->allFiles())->toBe([])
        ->and($this->line->fresh()?->cfdi_uuid)->toBeNull();
});

it('never reaches a line of another company', function (): void {
    $other = ExpenseLine::factory()->actual()->create();

    expect(fn () => resolve(AttachReceipt::class)->handle($other->id, null, null, receiptFixture('photo.jpg')))->toThrow(ModelNotFoundException::class)
        ->and(receiptDisk()->allFiles())->toBe([]);
});

it('leaves nothing behind when the line cannot be saved', function (): void {
    ExpenseLine::saving(fn () => throw new RuntimeException('database down'));

    expect(fn () => resolve(AttachReceipt::class)->handle($this->line->id, null, receiptFixture('policy.pdf'), receiptFixture('photo.jpg')))->toThrow(RuntimeException::class, 'database down')
        ->and(receiptDisk()->allFiles())->toBe([])
        ->and(($this->used)())->toBe(0);
});

it('gives the room back when the disk fails to write a receipt', function (): void {
    Storage::shouldReceive('disk')->andReturn(Mockery::mock(FilesystemAdapter::class, fn ($mock) => $mock->shouldReceive('put')->andReturn(false)));

    expect(fn () => resolve(ReceiptFiles::class)->put("receipts/{$this->tenant->id}/recibo.pdf", str_repeat('x', 100)))->toThrow(RuntimeException::class, 'The file could not be stored.');

    expect(($this->used)())->toBe(0);
});

it('refuses as a used invoice only the violation of its own index, and still leaves nothing behind for any other', function (): void {
    invoicedCompany();
    // Another unique violation inside the save: the row's own primary key taken twice.
    ExpenseLine::saving(function (ExpenseLine $line): void {
        DB::table('expense_lines')->insert((array) DB::table('expense_lines')->where('id', $line->id)->first());
    });

    expect(fn () => resolve(AttachReceipt::class)->handle($this->line->id, expenseInvoice(), receiptFixture('policy.pdf'), null))
        ->toThrow(fn (UniqueConstraintViolationException $violation) => expect($violation->index)->toBe('expense_lines_pkey'))
        ->and(receiptDisk()->allFiles())->toBe([])
        ->and(($this->used)())->toBe(0);
});

it('keeps the very bytes of the XML it was given, the same the reader read', function (): void {
    $path = resolve(ReceiptFiles::class)->keepXml('<cfdi:Comprobante/>', $this->tenant->id);

    expect(receiptDisk()->get($path))->toBe('<cfdi:Comprobante/>')->and($path)->toEndWith('.xml');
});

it('queues the check of the SAT for an invoice, once everything is saved, only when the SAT is switched on; off, it is never asked', function (bool $enabled, ?SatStatus $status): void {
    invoicedCompany();
    config(['expenses.sat_enabled' => $enabled]);
    Queue::fake();

    $line = resolve(AttachReceipt::class)->handle($this->line->id, expenseInvoice(), null, null);

    expect($line->fresh()?->sat_status)->toBe($status);
    expect(Queue::pushed(VerifyCfdi::class)->map(fn (VerifyCfdi $job): array => [$job->tenantId, $job->lineId])->all())
        ->toBe($enabled ? [[$this->tenant->id, $line->id]] : []);
})->with(['on' => [true, SatStatus::Pending], 'off' => [false, null]]);

it('queues no check of the SAT for a receipt without invoice, nor for an invoice it refused', function (): void {
    invoicedCompany();
    config(['expenses.sat_enabled' => true]);
    Queue::fake();
    $raced = false;
    ExpenseLine::saving(function (ExpenseLine $line) use (&$raced): void {
        if ($raced || $line->cfdi_uuid === null) {
            return;
        }

        $raced = true;
        ExpenseLine::withoutEvents(fn () => ExpenseLine::factory()->invoiced((string) $line->cfdi_uuid)->create(['tenant_id' => $line->tenant_id, 'request_id' => $line->request_id, 'category_id' => $line->category_id]));
    });

    resolve(AttachReceipt::class)->handle($this->line->id, null, null, receiptFixture('photo.jpg'));
    expect(invoiceRefusal(fn () => resolve(AttachReceipt::class)->handle($this->line->id, expenseInvoice(), null, null)))->toBe('invoice_used');

    Queue::assertNotPushed(VerifyCfdi::class);
});

// Replacing a receipt from the portal (diseño §5.4): only the person's own line, of a released advance or rejected by
// accounting, and only an actual one. The new receipt takes the place of the old, whose files go and give their room back.

/** The line of Ana, rejected by accounting in the review of her reimbursement, with the photo she sent. */
function rejectedLine(): ExpenseLine
{
    ExpenseRequest::query()->whereKey(test()->line->request_id)->update(['status' => 'in_review', 'approver_employee_id' => null]);
    $line = resolve(AttachReceipt::class)->handle(test()->line->id, null, null, receiptFixture('photo.jpg'));
    $line->forceFill(['status' => LineStatus::Rejected, 'rejection_reason' => 'La foto no se lee.', 'reviewed_at' => now()->subDay()])->save();

    return $line;
}

it('replaces a rejected receipt: the line waits for accounting again, and the old files go with their room', function (): void {
    $old = rejectedLine()->photo_path;

    $line = resolve(AttachReceipt::class)->replace($this->line->id, $this->ana->id, null, receiptFixture('policy.pdf'), null);

    // Waiting for accounting again: reviewed by nobody yet (C-29).
    expect($line->fresh()?->only(['status', 'rejection_reason', 'photo_path', 'reviewed_at']))->toBe(['status' => LineStatus::Pending, 'rejection_reason' => null, 'photo_path' => null, 'reviewed_at' => null])
        ->and($line->pdf_path)->toEndWith('.pdf')
        ->and(receiptDisk()->exists($old ?? ''))->toBeFalse()
        ->and(receiptDisk()->allFiles())->toBe([$line->pdf_path])
        ->and(($this->used)())->toBe(receiptDisk()->size($line->pdf_path ?? ''));
});

it('asks why of a rejected receipt replaced past the policy, the one written now over the one it had (C-17)', function (?string $now, ?string $kept, ?string $refusal, ?string $why): void {
    ExpensePolicy::factory()->create(['tenant_id' => $this->tenant->id, 'no_invoice_cap_cents' => 300_00]);
    $old = rejectedLine();
    $old->forceFill(['overrun_reason' => $kept])->save();

    expect(attachRefusal(fn () => resolve(AttachReceipt::class)->replace($this->line->id, $this->ana->id, null, receiptFixture('policy.pdf'), null, $now)))->toBe($refusal)
        ->and($this->line->fresh()?->only(['status', 'overrun_reason']))->toBe(['status' => $refusal === null ? LineStatus::Pending : LineStatus::Rejected, 'overrun_reason' => $why])
        ->and(receiptDisk()->allFiles())->toHaveCount(1);
})->with([
    'none' => [null, null, 'overrun_reason_missing', null],
    'blank' => ['  ', null, 'overrun_reason_missing', null],
    'written now' => ['  Era de noche  ', 'Llovía', null, 'Era de noche'],
    'kept' => [null, 'Llovía', null, 'Llovía'],
]);

it('asks no why of a rejected receipt replaced within the policy, nor of an advance still being proven (P14)', function (): void {
    ExpensePolicy::factory()->create(['tenant_id' => $this->tenant->id, 'no_invoice_cap_cents' => 300_00]);
    $advance = ExpenseRequest::factory()->status(RequestStatus::Released)->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id]);
    $proving = ExpenseLine::factory()->actual()->create(['tenant_id' => $this->tenant->id, 'request_id' => $advance->id, 'category_id' => $this->taxi->id, 'amount_cents' => 350_00]);
    rejectedLine();
    $this->line->forceFill(['amount_cents' => 300_00])->save();

    $within = resolve(AttachReceipt::class)->replace($this->line->id, $this->ana->id, null, receiptFixture('policy.pdf'), null, 'Sobra');
    $past = resolve(AttachReceipt::class)->replace($proving->id, $this->ana->id, null, null, receiptFixture('photo.png'));

    expect($within->fresh()?->only(['exceeds_policy', 'overrun_reason']))->toBe(['exceeds_policy' => false, 'overrun_reason' => null])
        ->and($past->fresh()?->only(['exceeds_policy', 'overrun_reason']))->toBe(['exceeds_policy' => true, 'overrun_reason' => null]);
});

it('hands the request back to accounting once a rejected receipt is replaced: its days count from today', function (): void {
    rejectedLine();
    ExpenseRequest::query()->whereKey($this->line->request_id)->update(['step_started_on' => '2026-11-02', 'owner_alerted_at' => '2026-11-06 06:50:00']);

    resolve(AttachReceipt::class)->replace($this->line->id, $this->ana->id, null, receiptFixture('policy.pdf'), null);

    $request = ExpenseRequest::query()->findOrFail($this->line->request_id);
    expect($request->step_started_on->toDateString())->toBe('2026-11-18')
        ->and($request->owner_alerted_at)->toBeNull();
});

it('tells accounting a request is back for review once a rejected receipt is replaced, never while an advance is being proven', function (): void {
    $carla = memberOf($this->tenant, TenantRole::Accounting);
    rejectedLine();
    Queue::fake();

    resolve(AttachReceipt::class)->replace($this->line->id, $this->ana->id, null, receiptFixture('policy.pdf'), null);

    Queue::assertPushed(ExpenseToAccounting::class, 1);
    Queue::assertPushed(ExpenseToAccounting::class, fn (ExpenseToAccounting $job): bool => $job->requestId === $this->line->request_id && $job->status === RequestStatus::InReview && $job->userId === $carla->id);

    $advance = ExpenseRequest::factory()->status(RequestStatus::Released)->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id]);
    $proving = ExpenseLine::factory()->actual()->create(['tenant_id' => $this->tenant->id, 'request_id' => $advance->id, 'category_id' => $this->taxi->id, 'amount_cents' => 350_00]);
    // Another ticket: the same one is already held by the line of the reimbursement (money M6).
    resolve(AttachReceipt::class)->replace($proving->id, $this->ana->id, null, null, receiptFixture('photo.png'));

    Queue::assertPushed(ExpenseToAccounting::class, 1);
});

it('hands back to accounting the proof of an advance in review whose receipt was rejected, as it does a reimbursement', function (): void {
    $advance = ExpenseRequest::factory()->status(RequestStatus::InReview)->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'step_started_on' => '2026-11-02']);
    $line = ExpenseLine::factory()->actual()->create(['tenant_id' => $this->tenant->id, 'request_id' => $advance->id, 'category_id' => $this->taxi->id, 'amount_cents' => 350_00, 'status' => LineStatus::Rejected, 'rejection_reason' => 'La foto no se lee.', 'photo_path' => 'receipts/old.jpg']);

    resolve(AttachReceipt::class)->replace($line->id, $this->ana->id, null, receiptFixture('policy.pdf'), null);

    expect($advance->fresh()?->step_started_on->toDateString())->toBe('2026-11-18');
});

it('waits for the lock of the request before it replaces a receipt, and keeps nothing', function (): void {
    rejectedLine();
    LockProbe::hold(RequestLock::TAKE, [RequestLock::key($this->line->request_id)]);

    expect(fn () => resolve(AttachReceipt::class)->replace($this->line->id, $this->ana->id, null, receiptFixture('policy.pdf'), null))->toThrow(fn (QueryException $timeout) => expect($timeout->getCode())->toBe('55P03'))
        ->and($this->line->fresh()?->only(['status', 'pdf_path']))->toBe(['status' => LineStatus::Rejected, 'pdf_path' => null]);
});

it('logs the receipt attached with its line, its request, how many files and its marks, nothing of what it says', function (): void {
    Log::spy();

    $line = resolve(AttachReceipt::class)->handle($this->line->id, null, receiptFixture('policy.pdf'), null);

    Log::shouldHaveReceived('info')->with('expenses.receipt_attached', [
        'line_id' => $line->id,
        'request_id' => $line->request_id,
        'files' => 1,
        'deductible' => false,
        'exceeds_policy' => false,
    ])->once();
});

it('replaces an invoice with a photo, and the line keeps nothing of the invoice', function (): void {
    invoicedCompany();
    ExpenseRequest::query()->whereKey($this->line->request_id)->update(['status' => 'in_review', 'approver_employee_id' => null]);
    resolve(AttachReceipt::class)->handle($this->line->id, expenseInvoice(), null, null)
        ->forceFill(['status' => LineStatus::Rejected, 'rejection_reason' => 'No es de este viaje.', 'sat_status' => SatStatus::Valid, 'sat_checked_at' => now()])->save();

    $line = resolve(AttachReceipt::class)->replace($this->line->id, $this->ana->id, null, null, receiptFixture('photo.jpg'))->fresh();

    expect($line?->only(['cfdi_uuid', 'issuer_rfc', 'issuer_name', 'receiver_rfc', 'cfdi_total_cents', 'xml_path', 'sat_status', 'sat_checked_at', 'deductible']))->toBe([
        'cfdi_uuid' => null, 'issuer_rfc' => null, 'issuer_name' => null, 'receiver_rfc' => null, 'cfdi_total_cents' => null, 'xml_path' => null, 'sat_status' => null, 'sat_checked_at' => null, 'deductible' => false,
    ])->and(receiptDisk()->allFiles())->toBe([$line?->photo_path]);
});

it('takes the same invoice again on its own line, with the PDF that was missing', function (): void {
    invoicedCompany();
    ExpenseRequest::query()->whereKey($this->line->request_id)->update(['status' => 'in_review', 'approver_employee_id' => null]);
    resolve(AttachReceipt::class)->handle($this->line->id, expenseInvoice(), null, null)->forceFill(['status' => LineStatus::Rejected, 'rejection_reason' => 'Falta el PDF.'])->save();

    $line = resolve(AttachReceipt::class)->replace($this->line->id, $this->ana->id, expenseInvoice(), receiptFixture('policy.pdf'), null);

    expect($line->cfdi_uuid)->not->toBeNull()->and($line->pdf_path)->toEndWith('.pdf')->and(receiptDisk()->allFiles())->toHaveCount(2);
});

it('takes a receipt for an actual line of the person\'s released advance', function (): void {
    ExpenseRequest::query()->whereKey($this->line->request_id)->update(['kind' => 'advance', 'status' => 'released', 'approver_employee_id' => null, 'released_cents' => 1_000_00, 'released_at' => now(), 'proof_due_on' => '2026-11-30']);

    expect(resolve(AttachReceipt::class)->replace($this->line->id, $this->ana->id, null, null, receiptFixture('photo.jpg'))->photo_path)->not->toBeNull();
});

it('never reaches the line of someone else, nor of another company', function (Closure $line): void {
    rejectedLine();

    expect(fn () => resolve(AttachReceipt::class)->replace($line()->id, $this->ana->id, null, null, receiptFixture('photo.jpg')))->toThrow(ModelNotFoundException::class);
})->with([
    'of a colleague' => [fn () => ExpenseLine::factory()->actual()->create(['tenant_id' => test()->tenant->id, 'request_id' => ExpenseRequest::factory()->reimbursement()->status(RequestStatus::InReview)->create(['tenant_id' => test()->tenant->id])->id, 'status' => LineStatus::Rejected, 'rejection_reason' => 'No.'])],
    'of another company' => [fn () => ExpenseLine::factory()->actual()->create()],
]);

it('takes no receipt for a line accounting has not rejected, nor of a request that is over', function (string $status, LineStatus $lineStatus): void {
    rejectedLine();
    ExpenseRequest::query()->whereKey($this->line->request_id)->update(['status' => $status, 'cancelled_at' => now(), 'approver_employee_id' => $this->ana->id]);
    ExpenseLine::query()->whereKey($this->line->id)->update(['status' => $lineStatus]);

    expect(attachRefusal(fn () => resolve(AttachReceipt::class)->replace($this->line->id, $this->ana->id, null, null, receiptFixture('photo.png'))))->toBe('line_closed')
        ->and(receiptDisk()->allFiles())->toHaveCount(1);
})->with([
    'pending in the review' => ['in_review', LineStatus::Pending],
    'accepted in the review' => ['in_review', LineStatus::Accepted],
    'rejected, of a cancelled request' => ['cancelled', LineStatus::Rejected],
    'with the managers' => ['awaiting_manager', LineStatus::Pending],
]);

it('takes no receipt for an estimated line', function (): void {
    $estimate = ExpenseLine::factory()->create(['tenant_id' => $this->tenant->id, 'request_id' => $this->line->request_id, 'category_id' => $this->taxi->id]);

    expect(attachRefusal(fn () => resolve(AttachReceipt::class)->handle($estimate->id, null, null, receiptFixture('photo.jpg'))))->toBe('line_estimate')
        ->and(receiptDisk()->allFiles())->toBe([]);
});

it('keeps the old receipt when the new one is refused', function (): void {
    $old = rejectedLine()->photo_path;

    expect(attachRefusal(fn () => resolve(AttachReceipt::class)->replace($this->line->id, $this->ana->id, null, receiptWith('texto plano'), null)))->toBe('receipt_unreadable')
        ->and(receiptDisk()->allFiles())->toBe([$old])
        ->and($this->line->fresh()?->only(['status', 'photo_path']))->toBe(['status' => LineStatus::Rejected, 'photo_path' => $old]);
});

it('refuses an XML heavier than its limit as an invoice, never as a photo or a PDF', function (): void {
    config(['expenses.max_xml_kb' => 0]);

    expect(attachRefusal(fn () => resolve(ReceiptFiles::class)->keepXml('<cfdi:Comprobante/>', $this->tenant->id)))->toBe('invoice_too_large')
        ->and(App\Modules\Expenses\Http\Requests\PortalExpenseRequest::refusal(new RequestRefused('invoice_too_large', 2))->errors())->toBe(['invoice_2' => ['El archivo pasa de 0 MB.']]);
});

// The same receipt never pays twice (auditoría 2026-11-30, money M6): a photo or a PDF without invoice, sent again (the
// retry of a phone with poor signal, or the same ticket weeks later), is refused within the company as an invoice is.

/** Another live line of Ana's company, in a request of its own, already holding `$receipt` as its photo. */
function lineHolding(string $receipt): ExpenseLine
{
    $request = ExpenseRequest::factory()->reimbursement()->create(['tenant_id' => test()->tenant->id, 'employee_id' => test()->ana->id]);
    $line = ExpenseLine::factory()->actual()->create(['tenant_id' => test()->tenant->id, 'request_id' => $request->id, 'category_id' => test()->taxi->id, 'amount_cents' => 350_00]);

    return resolve(AttachReceipt::class)->handle($line->id, null, null, $receipt);
}

it('refuses a photo or a PDF another live line of the company already holds, and keeps nothing of it', function (?string $pdf, ?string $photo): void {
    lineHolding(receiptFixture('photo.jpg'));
    $pdf === null ?: resolve(AttachReceipt::class)->handle(lineHolding(receiptFixture('photo.png'))->id, null, $pdf, null);
    $kept = receiptDisk()->allFiles();

    expect(attachRefusal(fn () => resolve(AttachReceipt::class)->handle($this->line->id, null, $pdf, $photo)))->toBe('receipt_used')
        ->and(receiptDisk()->allFiles())->toEqualCanonicalizing($kept)
        ->and($this->line->fresh()?->only(['pdf_path', 'photo_path', 'receipt_sha256']))->toBe(['pdf_path' => null, 'photo_path' => null, 'receipt_sha256' => null]);
})->with([
    'the same photo' => [null, fn () => receiptFixture('photo.jpg')],
    'the same PDF' => [fn () => receiptFixture('policy.pdf'), null],
]);

it('keeps the fingerprint of the file as it came, before the photo is re-encoded', function (): void {
    $line = resolve(AttachReceipt::class)->handle($this->line->id, null, null, receiptFixture('photo-with-gps.jpg'));

    expect($line->fresh()?->receipt_sha256)->toBe(hash_file('sha256', receiptFixture('photo-with-gps.jpg')));
});

it('keeps no fingerprint for an invoice: its UUID already keeps it from paying twice', function (): void {
    invoicedCompany();

    expect(resolve(AttachReceipt::class)->handle($this->line->id, expenseInvoice(), receiptFixture('policy.pdf'), null)->fresh()?->receipt_sha256)->toBeNull();
});

it('takes the same receipt again for the line that holds it, for another company, or once its line was voided', function (): void {
    $held = lineHolding(receiptFixture('photo.jpg'));
    $foreign = ExpenseLine::factory()->actual()->create();
    DB::table('expense_lines')->where('id', $foreign->id)->update(['receipt_sha256' => hash_file('sha256', receiptFixture('photo.png'))]);

    expect(resolve(AttachReceipt::class)->handle($held->id, null, null, receiptFixture('photo.jpg'))->receipt_sha256)->toBe(hash_file('sha256', receiptFixture('photo.jpg')))
        ->and(resolve(AttachReceipt::class)->handle($this->line->id, null, null, receiptFixture('photo.png'))->receipt_sha256)->toBe(hash_file('sha256', receiptFixture('photo.png')));

    ExpenseLine::voidOf($held->request_id);

    expect(lineHolding(receiptFixture('photo.jpg'))->receipt_sha256)->toBe(hash_file('sha256', receiptFixture('photo.jpg')));
});

it('refuses the same receipt sent twice at once (a retry from a phone): the database keeps one, and the other answers', function (): void {
    $raced = false;
    ExpenseLine::saving(function (ExpenseLine $line) use (&$raced): void {
        if ($raced || $line->receipt_sha256 === null) {
            return;
        }

        $raced = true;
        $other = ExpenseRequest::factory()->reimbursement()->create(['tenant_id' => $line->tenant_id, 'employee_id' => test()->ana->id]);
        ExpenseLine::withoutEvents(fn () => ExpenseLine::factory()->actual()->create(['tenant_id' => $line->tenant_id, 'request_id' => $other->id, 'category_id' => $line->category_id, 'receipt_sha256' => $line->receipt_sha256, 'photo_path' => 'receipts/ticket.jpg']));
    });

    expect(attachRefusal(fn () => resolve(AttachReceipt::class)->handle($this->line->id, null, null, receiptFixture('photo.jpg'))))->toBe('receipt_used')
        ->and($raced)->toBeTrue()
        ->and($this->line->fresh()?->only(['photo_path', 'receipt_sha256']))->toBe(['photo_path' => null, 'receipt_sha256' => null])
        ->and(receiptDisk()->allFiles())->toBe([])
        ->and(($this->used)())->toBe(0);
});

// Whether a receipt is held runs inside the transaction of the line, with the lock of the receipt taken (plan «Por enviar»,
// §4): nobody checks it while another keeps it. With another session holding that lock (the probe), the receipt waits, and
// nothing is kept.

it('waits for the lock of the invoice or the ticket before it checks who holds it, and keeps nothing', function (Closure $receipt, string $key): void {
    invoicedCompany();
    LockProbe::hold(ReceiptLock::TAKE, [ReceiptLock::keysInOrder($this->tenant->id, [$key])[0]]);

    expect(fn () => resolve(AttachReceipt::class)->handle($this->line->id, ...$receipt()))->toThrow(fn (QueryException $timeout) => expect($timeout->getCode())->toBe('55P03'))
        ->and(receiptDisk()->allFiles())->toBe([])
        ->and($this->line->fresh()?->only(['cfdi_uuid', 'receipt_sha256']))->toBe(['cfdi_uuid' => null, 'receipt_sha256' => null]);
})->with([
    'an invoice' => [fn (): array => [expenseInvoice(), receiptFixture('policy.pdf'), null], '5f8e2a1c-3b4d-4e6f-9a7b-1c2d3e4f5a6b'],
    'a ticket' => [fn (): array => [null, null, receiptFixture('photo.jpg')], hash_file('sha256', receiptFixture('photo.jpg')) ?: ''],
]);

it('says an invoice is used before what is wrong with its PDF or its amount', function (Closure $wrong): void {
    invoicedCompany();
    ExpenseLine::factory()->invoiced('5F8E2A1C-3B4D-4E6F-9A7B-1C2D3E4F5A6B')->create(['tenant_id' => $this->tenant->id, 'request_id' => $this->line->request_id, 'category_id' => $this->taxi->id]);

    expect(invoiceRefusal(fn () => resolve(AttachReceipt::class)->handle($this->line->id, expenseInvoice(), $wrong(), null)))->toBe('invoice_used')
        ->and(receiptDisk()->allFiles())->toBe([]);
})->with([
    'a PDF heavier than its limit' => [function (): string {
        config(['expenses.max_document_kb' => 0]);

        return receiptFixture('policy.pdf');
    }],
    'a PDF that is not one' => [fn (): string => receiptWith('texto plano')],
    'an amount above its total' => [function (): string {
        test()->line->forceFill(['amount_cents' => 10_403_21])->save();

        return receiptFixture('policy.pdf');
    }],
]);

it('says what is wrong with a ticket before that another line holds it', function (Closure $ticket, string $refusal): void {
    [$pdf, $photo] = $ticket();
    $request = ExpenseRequest::factory()->reimbursement()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id]);
    ExpenseLine::factory()->actual()->create(['tenant_id' => $this->tenant->id, 'request_id' => $request->id, 'category_id' => $this->taxi->id, 'receipt_sha256' => hash_file('sha256', $photo ?? $pdf), 'photo_path' => 'receipts/ticket.jpg']);

    expect(attachRefusal(fn () => resolve(AttachReceipt::class)->handle($this->line->id, null, $pdf, $photo)))->toBe($refusal)
        ->and(receiptDisk()->allFiles())->toBe([]);
})->with([
    'a photo heavier than its limit' => [function (): array {
        config(['expenses.max_photo_kb' => 0]);

        return [null, receiptFixture('photo-with-gps.jpg')];
    }, 'receipt_too_large'],
    'a PDF that is not one' => [fn (): array => [receiptWith('texto plano'), null], 'receipt_unreadable'],
]);

// An expense a person keeps to ask for later holds its invoice and its ticket for the whole company (C-08; plan «Por
// enviar», P1 and P2), and a line of any request never takes them while it does.

it('refuses an invoice or a ticket an expense kept to ask for later holds, and keeps nothing', function (Closure $held, Closure $receipt, string $refusal): void {
    invoicedCompany();
    $held();

    expect(attachRefusal(fn () => resolve(AttachReceipt::class)->handle($this->line->id, ...$receipt())))->toBe($refusal)
        ->and(receiptDisk()->allFiles())->toBe([])
        ->and(($this->used)())->toBe(0);
})->with([
    'the invoice, kept by the person' => [
        fn () => App\Modules\Expenses\Models\ExpenseDraft::factory()->invoiced('5f8e2a1c-3b4d-4e6f-9a7b-1c2d3e4f5a6b')->create(['tenant_id' => test()->tenant->id, 'employee_id' => test()->ana->id, 'category_id' => test()->taxi->id]),
        fn (): array => [expenseInvoice(), receiptFixture('policy.pdf'), null],
        'invoice_pending',
    ],
    'the invoice, kept by someone else' => [
        fn () => App\Modules\Expenses\Models\ExpenseDraft::factory()->invoiced('5f8e2a1c-3b4d-4e6f-9a7b-1c2d3e4f5a6b')->create(['tenant_id' => test()->tenant->id, 'category_id' => test()->taxi->id]),
        fn (): array => [expenseInvoice(), receiptFixture('policy.pdf'), null],
        'invoice_held',
    ],
    'the ticket' => [
        fn () => App\Modules\Expenses\Models\ExpenseDraft::factory()->ticket(hash_file('sha256', receiptFixture('photo.jpg')) ?: '')->create(['tenant_id' => test()->tenant->id, 'category_id' => test()->taxi->id]),
        fn (): array => [null, null, receiptFixture('photo.jpg')],
        'receipt_used',
    ],
]);
