<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Actions;

use App\Modules\Recruitment\Jobs\SendDataRequestAnswer;
use App\Modules\Recruitment\Models\DataRequest;
use Illuminate\Support\Facades\Log;

/**
 * «Reenviar respuesta» of an answered ARCO request: its email failed, or its link expired before the person used it. The
 * job issues a new link, which voids the one before, and the mark of the failed email is cleared.
 */
final readonly class ResendDataRequestAnswer
{
    public function handle(DataRequest $request, int $by): void
    {
        DataRequest::query()->whereKey($request->id)->update(['delivery_failed_at' => null]);
        SendDataRequestAnswer::dispatch($request->tenant_id, $request->id);
        Log::info('recruitment.data_request_answer_resent', ['data_request_id' => $request->id, 'by' => $by]);
    }
}
