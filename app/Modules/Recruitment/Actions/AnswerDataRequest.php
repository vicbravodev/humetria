<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Actions;

use App\Actions\RecordAudit;
use App\Modules\Recruitment\Jobs\SendDataRequestAnswer;
use App\Modules\Recruitment\Models\DataRequest;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * «Registrar respuesta» of an ARCO request: it is answered, by whom and when, and the person gets the company's email; to a
 * request for access it carries the copy of their data (SendDataRequestAnswer). Only an open request: of two answers at
 * once, the second answers nothing and sends nothing.
 */
final readonly class AnswerDataRequest
{
    public function __construct(private RecordAudit $audit) {}

    /** @return bool whether it answered it now */
    public function handle(DataRequest $request, int $by): bool
    {
        return DB::transaction(function () use ($request, $by): bool {
            $answered = DataRequest::query()->whereKey($request->id)->where('status', 'open')
                ->update(['status' => 'answered', 'answered_at' => CarbonImmutable::now(), 'answered_by_user_id' => $by]) === 1;

            if (! $answered) {
                return false;
            }

            $this->audit->handle('recruitment.data_request_answered', $request, ['kind' => $request->type->value]);
            Log::info('recruitment.data_request_answered', ['data_request_id' => $request->id, 'type' => $request->type->value, 'by' => $by]);
            SendDataRequestAnswer::dispatch($request->tenant_id, $request->id);

            return true;
        });
    }
}
