<?php

declare(strict_types=1);

use App\Modules\Expenses\Contracts\CfdiVerifier;
use App\Modules\Expenses\Data\CfdiVerdict;
use App\Modules\Expenses\Enums\LineStatus;
use App\Modules\Expenses\Enums\RequestStatus;
use App\Modules\Expenses\Enums\SatStatus;
use App\Modules\Expenses\Jobs\VerifyCfdi;
use App\Modules\Expenses\Models\ExpenseLine;
use App\Modules\Expenses\Models\ExpenseRequest;
use App\Modules\Expenses\Providers\ExpensesServiceProvider;
use App\Modules\Expenses\Support\CfdiReader;
use App\Modules\Expenses\Support\FakeCfdiVerifier;
use App\Modules\Expenses\Support\NullCfdiVerifier;
use App\Modules\Expenses\Support\SatCfdiVerifier;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Queue\Jobs\FakeJob;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

mutates(VerifyCfdi::class);
mutates(NullCfdiVerifier::class);

// The SAT is asked in the background whether the CFDI of a line is still valid (diseño §5.3). Nothing waits for it: the
// job writes only what the SAT said and when, and tries again later while the SAT does not answer.

beforeEach(function (): void {
    $this->travelTo('2026-11-20 18:00:00');
    config(['filesystems.expense_files' => 'fake-expense_files']);
    Storage::fake('fake-expense_files');
    workIn($this->tenant = Tenant::factory()->create());
    $this->request = ExpenseRequest::factory()->reimbursement()->create(['tenant_id' => $this->tenant->id]);
    Storage::disk('fake-expense_files')->put('receipts/invoice.xml', (string) file_get_contents(expenseInvoice()));
    $this->line = ExpenseLine::factory()->invoiced('5F8E2A1C-3B4D-4E6F-9A7B-1C2D3E4F5A6B')->create(['tenant_id' => $this->tenant->id, 'request_id' => $this->request->id]);
    app()->instance(CfdiVerifier::class, $this->sat = new FakeCfdiVerifier);
});

/** Runs the job with its retries recorded instead of queued. */
function verifyLine(string $tenantId, string $lineId): VerifyCfdi
{
    $job = (new VerifyCfdi($tenantId, $lineId))->withFakeQueueInteractions();
    app()->call([$job, 'handle']);

    return $job;
}

it('marks valid a CFDI the SAT says is Vigente, asking with what its XML says', function (): void {
    $job = verifyLine($this->tenant->id, $this->line->id);

    workIn($this->tenant);
    $line = ExpenseLine::query()->findOrFail($this->line->id);
    expect($line->sat_status)->toBe(SatStatus::Valid)
        ->and($line->sat_checked_at?->toDateTimeString())->toBe('2026-11-20 18:00:00')
        ->and($this->sat->asked())->toHaveCount(1)
        ->and($this->sat->asked()[0]->uuid)->toBe('5F8E2A1C-3B4D-4E6F-9A7B-1C2D3E4F5A6B')
        ->and($this->sat->asked()[0]->issuerRfc)->toBe('AAA010101AAA')
        ->and($this->sat->asked()[0]->receiverRfc)->toBe('XAXX010101000')
        ->and($this->sat->asked()[0]->totalCents)->toBe(10_403_20);
    $job->assertNotReleased();
});

it('marks a cancelled CFDI and touches nothing else of the line nor its request: approving it does not wait for the SAT', function (): void {
    $this->sat->script(new CfdiVerdict('cancelled'));
    $before = $this->line->fresh()?->getAttributes();

    verifyLine($this->tenant->id, $this->line->id);

    workIn($this->tenant);
    $line = $this->line->fresh();
    expect($line?->sat_status)->toBe(SatStatus::Cancelled)
        ->and($line?->status)->toBe(LineStatus::Pending)
        ->and(array_diff_key($line?->getAttributes() ?? [], ['sat_status' => 0, 'sat_checked_at' => 0]))->toBe(array_diff_key($before ?? [], ['sat_status' => 0, 'sat_checked_at' => 0]))
        ->and($this->request->fresh()?->status)->toBe(RequestStatus::AwaitingManager);
});

it('marks a CFDI the SAT does not know', function (): void {
    $this->sat->script(new CfdiVerdict('not_found'));

    verifyLine($this->tenant->id, $this->line->id);

    workIn($this->tenant);
    expect($this->line->fresh()?->sat_status)->toBe(SatStatus::NotFound);
});

it('tries again later while the SAT does not answer, the line unavailable meanwhile', function (): void {
    $this->sat->script(new CfdiVerdict('unavailable'));

    $job = verifyLine($this->tenant->id, $this->line->id);

    $job->assertReleased(60);
    workIn($this->tenant);
    expect($this->line->fresh()?->sat_status)->toBe(SatStatus::Unavailable)
        ->and($this->line->fresh()?->sat_checked_at?->toDateTimeString())->toBe('2026-11-20 18:00:00');
});

it('waits longer each time the SAT does not answer', function (int $attempt, int $delay): void {
    $this->sat->script(new CfdiVerdict('unavailable'));
    $job = (new VerifyCfdi($this->tenant->id, $this->line->id))->withFakeQueueInteractions();
    $job->job->attempts = $attempt;

    app()->call([$job, 'handle']);

    $job->assertReleased($delay);
})->with([
    'the second' => [2, 300],
    'the third' => [3, 900],
    'any after' => [9, 900],
]);

it('retries without limit of attempts but for two days, and three real failures end it', function (): void {
    $job = new VerifyCfdi($this->tenant->id, $this->line->id);

    expect($job)->toBeInstanceOf(ShouldQueueAfterCommit::class)
        ->and($job->tries)->toBe(0)
        ->and($job->maxExceptions)->toBe(3)
        ->and($job->backoff())->toBe([60, 300, 900])
        ->and($job->retryUntil()->getTimestamp())->toBe(now()->addDays(2)->getTimestamp())
        ->and($job->queue)->toBeNull();
});

it('ends quietly when the line is gone, or of another company', function (): void {
    $id = $this->line->id;
    $this->line->delete();
    $other = Tenant::factory()->create();

    verifyLine($this->tenant->id, $id);
    verifyLine($other->id, $id);

    expect($this->sat->asked())->toBe([]);
});

it('ends quietly when the line has no CFDI', function (): void {
    $plain = ExpenseLine::factory()->actual()->create(['tenant_id' => $this->tenant->id, 'request_id' => $this->request->id]);

    $job = verifyLine($this->tenant->id, $plain->id);

    workIn($this->tenant);
    expect($this->sat->asked())->toBe([])->and($plain->fresh()?->sat_status)->toBeNull();
    $job->assertNotReleased();
});

it('logs the line and the state, never the RFCs nor the UUID', function (): void {
    Log::spy();

    verifyLine($this->tenant->id, $this->line->id);

    Log::shouldHaveReceived('info')->with('expenses.cfdi_checked', ['line_id' => $this->line->id, 'state' => 'valid'])->once();
});

it('asks the SAT only when it is switched on', function (bool $enabled, string $verifier): void {
    config(['expenses.sat_enabled' => $enabled]);
    app()->forgetInstance(CfdiVerifier::class);
    (new ExpensesServiceProvider(app()))->register();

    expect(resolve(CfdiVerifier::class))->toBeInstanceOf($verifier);
})->with([
    'on' => [true, SatCfdiVerifier::class],
    'off' => [false, NullCfdiVerifier::class],
]);

it('says unavailable without calling the SAT when it is switched off', function (): void {
    expect((new NullCfdiVerifier)->verify(CfdiReader::read((string) file_get_contents(expenseInvoice())))->state)->toBe('unavailable');
});

/** A job of the queue whose deadline (the retryUntil of its payload) is `$seconds` from now. */
function jobDueIn(int $seconds): FakeJob
{
    return new class($seconds) extends FakeJob
    {
        public function __construct(private readonly int $seconds) {}

        public function retryUntil(): int
        {
            return now()->addSeconds($this->seconds)->getTimestamp();
        }
    };
}

it('gives up quietly, the line unavailable, when the next try would come after its two days', function (int $left, bool $released): void {
    $this->sat->script(new CfdiVerdict('unavailable'));
    $job = (new VerifyCfdi($this->tenant->id, $this->line->id))->withFakeQueueInteractions();
    $job->job = jobDueIn($left);

    app()->call([$job, 'handle']);

    expect($job->job->isReleased())->toBe($released);
    workIn($this->tenant);
    expect($this->line->fresh()?->sat_status)->toBe(SatStatus::Unavailable);
})->with([
    'a minute after the deadline' => [59, false],
    'just in time' => [61, true],
]);

it('marks the line unavailable, without trying again, when its XML is gone or no longer reads', function (string $reason): void {
    Log::spy();
    $reason === 'missing'
        ? Storage::disk('fake-expense_files')->delete('receipts/invoice.xml')
        : Storage::disk('fake-expense_files')->put('receipts/invoice.xml', 'no soy un CFDI');

    $job = verifyLine($this->tenant->id, $this->line->id);

    $job->assertNotReleased();
    workIn($this->tenant);
    expect($this->line->fresh()?->sat_status)->toBe(SatStatus::Unavailable)
        ->and($this->line->fresh()?->sat_checked_at?->toDateTimeString())->toBe('2026-11-20 18:00:00')
        ->and($this->sat->asked())->toBe([]);
    Log::shouldHaveReceived('warning')->with('expenses.cfdi_check_failed', ['line_id' => $this->line->id, 'reason' => $reason])->once();
})->with([
    'gone' => 'missing',
    'broken' => 'unreadable',
]);

it('ends quietly when the company is gone', function (): void {
    verifyLine((string) Str::uuid(), $this->line->id);

    expect($this->sat->asked())->toBe([]);
});

it('logs the state only when it changes', function (): void {
    $this->line->forceFill(['sat_status' => SatStatus::Unavailable])->save();
    $this->sat->script(new CfdiVerdict('unavailable'));
    Log::spy();

    verifyLine($this->tenant->id, $this->line->id);

    Log::shouldNotHaveReceived('info', ['expenses.cfdi_checked', ['line_id' => $this->line->id, 'state' => 'unavailable']]);
});
