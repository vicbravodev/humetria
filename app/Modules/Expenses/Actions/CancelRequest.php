<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Actions;

use App\Modules\Expenses\Enums\LineStatus;
use App\Modules\Expenses\Enums\RequestStatus;
use App\Modules\Expenses\Exceptions\RequestRefused;
use App\Modules\Expenses\Models\ExpenseLine;
use App\Modules\Expenses\Models\ExpenseRequest;
use App\Modules\Expenses\Support\Decider;
use App\Modules\Expenses\Support\ProofClosing;
use App\Modules\Expenses\Support\RequestLock;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * The person cancels what they asked for (diseño §5.4): while it waits for a manager or for accounting, or once accounting
 * rejected one of its receipts, an advance or a reimbursement alike. An advance whose money was given keeps what is to be
 * returned: what accounting did not accept.
 */
final readonly class CancelRequest
{
    /**
     * @throws ModelNotFoundException<ExpenseRequest> when it is not a request of whoever cancels
     * @throws RequestRefused not_cancellable
     */
    public function handle(string $requestId, Decider $by): ExpenseRequest
    {
        ExpenseRequest::query()->where('employee_id', $by->employeeId ?? '')->findOrFail($requestId, ['id']);

        $request = DB::transaction(function () use ($requestId): ExpenseRequest {
            RequestLock::of($requestId);
            $request = ExpenseRequest::query()->lockForUpdate()->findOrFail($requestId);
            $waiting = in_array($request->status, [RequestStatus::AwaitingManager, RequestStatus::AwaitingAccounting], true);
            $rejected = $request->status === RequestStatus::InReview
                && ExpenseLine::query()->where('request_id', $requestId)->where('status', LineStatus::Rejected)->exists();

            if (! $waiting && ! $rejected) {
                throw new RequestRefused('not_cancellable');
            }

            $request->update([
                'status' => RequestStatus::Cancelled,
                'cancelled_at' => now(),
                'returned_cents' => $request->released_cents === null ? null : max(0, $request->released_cents - ProofClosing::proven($requestId)),
            ]);
            ExpenseLine::voidOf($requestId);

            return $request;
        });

        Log::info('expenses.request_cancelled', ['request_id' => $request->id, 'employee_id' => $request->employee_id, 'returned_cents' => $request->returned_cents]);

        return $request;
    }
}
