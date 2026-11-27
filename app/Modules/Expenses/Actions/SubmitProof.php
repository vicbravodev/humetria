<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Actions;

use App\Modules\Expenses\Enums\LinePhase;
use App\Modules\Expenses\Enums\RequestKind;
use App\Modules\Expenses\Enums\RequestStatus;
use App\Modules\Expenses\Exceptions\RequestRefused;
use App\Modules\Expenses\Models\ExpenseLine;
use App\Modules\Expenses\Models\ExpenseRequest;
use App\Modules\Expenses\Support\ExpenseNotifier;
use App\Modules\Expenses\Support\RequestLock;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * The person sends the proof of their advance (diseño §5.1): what they spent, each line with its receipt, goes to accounting
 * to be reviewed receipt by receipt. Without a line of what was spent there is nothing to send.
 */
final readonly class SubmitProof
{
    public function __construct(private ExpenseNotifier $notifier) {}

    /**
     * @throws ModelNotFoundException<ExpenseRequest> when the advance is not of this person
     * @throws RequestRefused line_closed (not a released advance), no_lines or receipt_missing
     */
    public function handle(string $requestId, string $employeeId): ExpenseRequest
    {
        ExpenseRequest::query()->where('employee_id', $employeeId)->findOrFail($requestId, ['id']);
        $lines = 0;

        $request = DB::transaction(function () use ($requestId, &$lines): ExpenseRequest {
            RequestLock::of($requestId);
            $request = ExpenseRequest::query()->lockForUpdate()->findOrFail($requestId);

            if ($request->kind !== RequestKind::Advance || $request->status !== RequestStatus::Released) {
                throw new RequestRefused('line_closed');
            }

            $spent = ExpenseLine::query()->where('request_id', $requestId)->where('phase', LinePhase::Actual)->get(['xml_path', 'pdf_path', 'photo_path']);
            $lines = $spent->count();

            if ($lines === 0) {
                throw new RequestRefused('no_lines');
            }

            if ($spent->contains(fn (ExpenseLine $line): bool => $line->xml_path === null && $line->pdf_path === null && $line->photo_path === null)) {
                throw new RequestRefused('receipt_missing');
            }

            // A new step of accounting: its business days count from today, and the owner may be told of it again.
            $request->update(['status' => RequestStatus::InReview, 'step_started_on' => CarbonImmutable::now(config()->string('app.display_timezone'))->toDateString(), 'owner_alerted_at' => null]);

            return $request;
        });

        Log::info('expenses.proof_submitted', ['request_id' => $request->id, 'employee_id' => $request->employee_id, 'lines' => $lines]);
        $this->notifier->moved($request);

        return $request;
    }
}
