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
 * The candidate asks for a copy of their data (ARCO, access) from their personal link: the legal clock starts on the
 * day it arrives in Mexico and runs `recruitment.data_request_days` natural days. Whoever attends the privacy of
 * candidates is told, once: an access request still open is not filed twice.
 */
final readonly class FileDataRequest
{
    public function handle(Candidate $candidate): DataRequest
    {
        $now = CarbonImmutable::now();
        // One open request of a kind per candidate (a partial unique index): of two taps at once, the second finds the first's.
        $request = DataRequest::query()->createOrFirst(['candidate_id' => $candidate->id, 'type' => DataRequestType::Access, 'status' => 'open'], [
            'tenant_id' => $candidate->tenant_id, 'received_at' => $now,
            'due_on' => $now->setTimezone(config()->string('app.display_timezone'))->addDays(config()->integer('recruitment.data_request_days'))->toDateString(),
        ]);

        if (! $request->wasRecentlyCreated) {
            return $request;
        }

        DataRequestReceived::dispatch($candidate->tenant_id, $request->id);
        Log::info('recruitment.data_request_filed', ['data_request_id' => $request->id, 'candidate_id' => $candidate->id, 'type' => DataRequestType::Access->value]);

        return $request;
    }
}
