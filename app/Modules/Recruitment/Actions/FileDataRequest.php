<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Actions;

use App\Modules\Recruitment\Enums\DataRequestType;
use App\Modules\Recruitment\Jobs\DataRequestReceived;
use App\Modules\Recruitment\Models\Candidate;
use App\Modules\Recruitment\Models\DataRequest;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Log;

/**
 * The candidate exercises an ARCO right from their personal link (C-09): a copy of their data, a correction, an erasure
 * or an opposition, the last two kinds with what they ask in their words. The legal clock starts on the day it arrives in
 * Mexico and runs `recruitment.data_request_days` natural days. Whoever attends the privacy of candidates is told, once:
 * a request of a kind still open is not filed twice. Their words never reach a log.
 */
final readonly class FileDataRequest
{
    public function handle(Candidate $candidate, DataRequestType $type = DataRequestType::Access, ?string $details = null): DataRequest
    {
        $now = CarbonImmutable::now();
        // One open request of a kind per candidate (a partial unique index): of two taps at once, the second finds the first's.
        $request = DataRequest::query()->createOrFirst(['candidate_id' => $candidate->id, 'type' => $type, 'status' => 'open'], [
            'tenant_id' => $candidate->tenant_id, 'received_at' => $now, 'details' => $details,
            'due_on' => $now->setTimezone(config()->string('app.display_timezone'))->addDays(config()->integer('recruitment.data_request_days'))->toDateString(),
        ]);

        if (! $request->wasRecentlyCreated) {
            return $request;
        }

        DataRequestReceived::dispatch($candidate->tenant_id, $request->id);
        Log::info('recruitment.data_request_filed', ['data_request_id' => $request->id, 'candidate_id' => $candidate->id, 'type' => $type->value]);

        return $request;
    }
}
