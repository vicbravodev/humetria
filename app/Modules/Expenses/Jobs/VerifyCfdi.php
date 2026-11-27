<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Jobs;

use App\Modules\Expenses\Contracts\CfdiVerifier;
use App\Modules\Expenses\Enums\SatStatus;
use App\Modules\Expenses\Models\ExpenseLine;
use App\Modules\Expenses\Support\CfdiReader;
use App\Modules\Expenses\Support\ReceiptFiles;
use App\Modules\Tenancy\Contracts\Companies;
use DateTimeInterface;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

/**
 * Asks the SAT whether the CFDI of a line is still valid (diseño §5.3), from the XML the line kept, and writes only what it
 * said and when: nothing in the flow waits for it. While the SAT does not answer the line is `unavailable` and the job
 * comes back later, for two days; after that it stays `unavailable`. A line that is gone, or has no CFDI, ends it quietly.
 *
 * `maxExceptions` instead of `tries`: a SAT that does not answer releases the job without spending attempts; only three
 * real failures do. The RFCs and the UUID never reach the logs.
 */
final class VerifyCfdi implements ShouldQueue, ShouldQueueAfterCommit
{
    use Queueable;

    public int $tries = 0;

    public int $maxExceptions = 3;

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
        $companies->enter($this->tenantId);
        $line = ExpenseLine::query()->find($this->lineId);

        if ($line?->xml_path === null) {
            return;
        }

        $state = SatStatus::from($verifier->verify(CfdiReader::read($files->read($line->xml_path)))->state);

        // Only what the SAT said and when: the line's own timestamps stay those of its last real change.
        ExpenseLine::withoutTimestamps(fn () => $line->forceFill(['sat_status' => $state, 'sat_checked_at' => now()])->save());
        Log::info('expenses.cfdi_checked', ['line_id' => $line->id, 'state' => $state->value]);

        if ($state === SatStatus::Unavailable) {
            $delays = $this->backoff();
            $this->release($delays[min($this->attempts(), count($delays)) - 1]);
        }
    }
}
