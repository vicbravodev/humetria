<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Jobs;

use App\Modules\Expenses\Contracts\CfdiVerifier;
use App\Modules\Expenses\Enums\SatStatus;
use App\Modules\Expenses\Exceptions\UnreadableCfdi;
use App\Modules\Expenses\Models\ExpenseLine;
use App\Modules\Expenses\Support\CfdiReader;
use App\Modules\Expenses\Support\ReceiptFiles;
use App\Modules\Tenancy\Contracts\Companies;
use DateTimeInterface;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use RuntimeException;

/**
 * Asks the SAT whether the CFDI of a line is still valid (diseño §5.3), from the XML the line kept, and writes only what it
 * said and when: nothing in the flow waits for it. While the SAT does not answer the line is `unavailable` and the job
 * comes back later, while its two days last; then it ends quietly, the line still `unavailable` (never a failed job per
 * invoice during a long outage). An XML gone or broken is `unavailable` at once: asking again would not fix it. A company
 * or a line that is gone, or a line without CFDI, ends it quietly.
 *
 * `maxExceptions` instead of `tries`: a SAT that does not answer releases the job without spending attempts; only three
 * real failures do. The RFCs and the UUID never reach the logs.
 */
final class VerifyCfdi implements ShouldQueue, ShouldQueueAfterCommit
{
    use Queueable;

    public int $tries = 0; // @pest-mutate-ignore: DecrementInteger,IncrementInteger

    public int $maxExceptions = 3; // @pest-mutate-ignore: DecrementInteger,IncrementInteger

    public function __construct(public readonly string $tenantId, public readonly string $lineId) {}

    /** @return list<int> */
    public function backoff(): array
    {
        return [60, 300, 900];
    }

    public function retryUntil(): DateTimeInterface
    {
        return now()->addDays(2);
    }

    public function handle(Companies $companies, CfdiVerifier $verifier, ReceiptFiles $files): void
    {
        try {
            $companies->enter($this->tenantId);
        } catch (InvalidArgumentException) {
            return;
        }

        $line = ExpenseLine::query()->find($this->lineId);

        if ($line?->xml_path === null) {
            return;
        }

        try {
            $facts = CfdiReader::read($files->read($line->xml_path));
        } catch (RuntimeException|UnreadableCfdi $broken) {
            $this->record($line, SatStatus::Unavailable);
            Log::warning('expenses.cfdi_check_failed', ['line_id' => $line->id, 'reason' => $broken instanceof UnreadableCfdi ? 'unreadable' : 'missing']);

            return;
        }

        $state = SatStatus::from($verifier->verify($facts)->state);
        $this->record($line, $state);

        if ($state === SatStatus::Unavailable) {
            $this->tryAgainLater();
        }
    }

    /** Only what the SAT said and when, logged when it changes: the line's own timestamps stay those of its last real change. */
    private function record(ExpenseLine $line, SatStatus $state): void
    {
        $changed = $line->sat_status !== $state;
        ExpenseLine::withoutTimestamps(fn () => $line->forceFill(['sat_status' => $state, 'sat_checked_at' => now()])->save());

        if ($changed) {
            Log::info('expenses.cfdi_checked', ['line_id' => $line->id, 'state' => $state->value]);
        }
    }

    /** Released only while the next try comes before the deadline the queue keeps in the job's payload. */
    private function tryAgainLater(): void
    {
        $delays = $this->backoff();
        $delay = $delays[min($this->attempts(), count($delays)) - 1];
        $deadline = $this->job?->retryUntil();

        if ($deadline === null || now()->addSeconds($delay)->getTimestamp() < $deadline) {
            $this->release($delay);
        }
    }
}
