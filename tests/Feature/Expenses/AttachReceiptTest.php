<?php

declare(strict_types=1);

use App\Modules\Billing\Models\UsageCounter;
use App\Modules\Expenses\Actions\AttachReceipt;
use App\Modules\Expenses\Enums\LineStatus;
use App\Modules\Expenses\Exceptions\RequestRefused;
use App\Modules\Expenses\Models\ExpenseCategory;
use App\Modules\Expenses\Models\ExpenseLine;
use App\Modules\Expenses\Models\ExpensePolicy;
use App\Modules\Expenses\Models\ExpenseRequest;
use App\Modules\Expenses\Support\ReceiptFiles;
use App\Modules\Organization\Models\Employee;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Storage;

mutates(AttachReceipt::class, ReceiptFiles::class);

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

it('keeps the mark of a line already above the cap of its category', function (): void {
    $this->line->forceFill(['exceeds_policy' => true])->save();

    expect(resolve(AttachReceipt::class)->handle($this->line->id, null, null, receiptFixture('photo.jpg'))->exceeds_policy)->toBeTrue();
});

it('does not read an invoice yet', function (): void {
    expect(attachRefusal(fn () => resolve(AttachReceipt::class)->handle($this->line->id, receiptFixture('expenses/cfdi40-income.xml'), null, null)))->toBe('invoice_not_ready')
        ->and(receiptDisk()->allFiles())->toBe([]);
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
