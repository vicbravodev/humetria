<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Actions;

use App\Modules\Expenses\Data\Decider;
use App\Modules\Expenses\Enums\LineStatus;
use App\Modules\Expenses\Enums\RequestStatus;
use App\Modules\Expenses\Enums\SettledBy;
use App\Modules\Expenses\Exceptions\RequestRefused;
use App\Modules\Expenses\Models\ExpenseLine;
use App\Modules\Expenses\Models\ExpenseRequest;
use App\Modules\Expenses\Support\ExpenseNotifier;
use App\Modules\Expenses\Support\ProofClosing;
use App\Modules\Expenses\Support\RequestLock;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * The person cancels what they asked for (diseño §5.4): while it waits for a manager or for accounting, or once accounting
 * rejected one of its receipts, an advance or a reimbursement alike. An advance whose money was given and not all proven is
 * left «Por devolver» (approved) instead, for accounting to confirm the return of what it did not accept; proven to the
 * cent, it is settled with nothing to return, what was accepted still proving it.
 */
final readonly class CancelRequest
{
    public function __construct(private ProofClosing $closing, private ExpenseNotifier $notifier) {}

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

            if ($request->released_cents !== null) {
                // Money was given: what the person gave up on frees its invoice, what was accepted still proves it. Still
                // owing, it waits for its return as any advance with something left over (final ruling #8); otherwise it
                // closes as accounting would (ProofClosing): settled, with the reimbursement of what was proven beyond it.
                ExpenseLine::query()->where('request_id', $requestId)->where('status', '<>', LineStatus::Accepted)->whereNull('voided_at')->update(['voided_at' => now()]);

                if (ProofClosing::owed($request) > 0) {
                    $request->update(['status' => RequestStatus::Approved]);

                    return $request;
                }

                // Settled by the person giving it up, not by accounting closing it: never to be undone (C-29).
                $this->closing->settle($request);
                $request->update(['returned_cents' => 0, 'settled_by' => SettledBy::Cancelled]);

                return $request;
            }

            $request->update(['status' => RequestStatus::Cancelled, 'cancelled_at' => now()]);
            ExpenseLine::voidOf($requestId);

            return $request;
        });

        // Left «Por devolver» by the person, not by accounting accepting the proof: accounting learns of it to confirm the return.
        if ($request->status === RequestStatus::Approved) {
            $this->notifier->cancelledOwing($request);
        }

        Log::info('expenses.request_cancelled', ['request_id' => $request->id, 'employee_id' => $request->employee_id, 'status' => $request->status->value, 'returned_cents' => $request->returned_cents]);

        return $request;
    }
}
