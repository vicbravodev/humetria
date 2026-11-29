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
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * «No gasté nada» (final ruling #3): the person says they spent nothing of their advance whose money was given. Nothing is
 * to be proven: the whole of it is to be returned (approved, «Por devolver») until accounting confirms it (ConfirmReturn).
 * Only of an advance still being proven without anything spent added: with something added, its proof is sent instead.
 */
final readonly class DeclareNothingSpent
{
    public function __construct(private ExpenseNotifier $notifier) {}

    /**
     * @throws ModelNotFoundException<ExpenseRequest> when the advance is not of this person
     * @throws RequestRefused line_closed (not a released advance) or lines_added
     */
    public function handle(string $requestId, string $employeeId): ExpenseRequest
    {
        ExpenseRequest::query()->where('employee_id', $employeeId)->findOrFail($requestId, ['id']);

        $request = DB::transaction(function () use ($requestId): ExpenseRequest {
            RequestLock::of($requestId);
            $request = ExpenseRequest::query()->lockForUpdate()->findOrFail($requestId);

            if ($request->kind !== RequestKind::Advance || $request->status !== RequestStatus::Released) {
                throw new RequestRefused('line_closed');
            }

            if (ExpenseLine::query()->where('request_id', $requestId)->where('phase', LinePhase::Actual)->exists()) {
                throw new RequestRefused('lines_added');
            }

            $request->update(['status' => RequestStatus::Approved]);

            return $request;
        });

        Log::info('expenses.nothing_spent', ['request_id' => $request->id, 'employee_id' => $request->employee_id, 'released_cents' => $request->released_cents]);
        $this->notifier->moved($request);

        return $request;
    }
}
