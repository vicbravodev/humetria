<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Actions;

use App\Actions\RecordAudit;
use App\Modules\Recruitment\Models\DataRequest;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * «Registrar entrega por otro medio» (R28): RH gave the answer to the person some other way, for someone without an email or
 * after the email never left. The day it was delivered (in Mexico) and how fulfil the request; the bitácora keeps it.
 */
final readonly class RecordDataRequestDelivery
{
    public function __construct(private RecordAudit $audit) {}

    public function handle(DataRequest $request, string $note, CarbonImmutable $deliveredOn, int $by): void
    {
        DB::transaction(function () use ($request, $note, $deliveredOn, $by): void {
            DataRequest::query()->whereKey($request->id)->update(['delivered_at' => $deliveredOn, 'delivery_note' => $note, 'delivery_failed_at' => null]);
            $this->audit->handle('recruitment.data_request_delivered', $request, ['kind' => $request->type->value, 'date' => $deliveredOn->setTimezone(config()->string('app.display_timezone'))->toDateString()]);
            Log::info('recruitment.data_request_delivered', ['data_request_id' => $request->id, 'by' => $by]);
        });
    }
}
