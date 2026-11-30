<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Actions;

use App\Modules\Expenses\Enums\RequestStatus;
use App\Modules\Expenses\Exceptions\AlreadyDecided;
use App\Modules\Expenses\Models\ExpenseRequest;
use App\Modules\Expenses\Models\ExpenseSetting;
use App\Modules\Expenses\Support\AccountingStep;
use App\Modules\Expenses\Support\BusinessDays;
use App\Modules\Expenses\Support\Decider;
use App\Modules\Expenses\Support\ExpenseNotifier;
use App\Support\Mxn;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * Accounting, or the owner in its place, releases the money of an advance its managers approved (diseño §5.1): all of it,
 * or less when it says so (never nothing nor more), and what it gives is what is to be proven, within the business days of the company after its last day (or after the day it is released, when that
 * comes later). The platform moves no money: it records that it
 * was given.
 */
final readonly class ReleaseAdvance
{
    public function __construct(private AccountingStep $step, private ExpenseNotifier $notifier) {}

    /**
     * @throws ModelNotFoundException<ExpenseRequest>
     * @throws AuthorizationException when whoever decides asked for it
     * @throws ValidationException when it is a reimbursement, or the amount is not above zero and at most what was approved
     * @throws AlreadyDecided
     */
    public function handle(string $requestId, Decider $by, ?int $cents = null): ExpenseRequest
    {
        $request = DB::transaction(function () use ($requestId, $by, $cents): ExpenseRequest {
            $request = $this->step->take($requestId, $by);
            $cents ??= $request->amount_cents;

            if ($cents <= 0 || $cents > $request->amount_cents) {
                throw ValidationException::withMessages(['amount' => 'Entrega más de '.Mxn::withCode(0).' y no más de lo aprobado ('.Mxn::withCode($request->amount_cents).').']);
            }

            // Counted from its last day, or from today in Mexico City when the money is given after the trip ended.
            $today = CarbonImmutable::parse(CarbonImmutable::now(config()->string('app.display_timezone'))->toDateString());
            $request->update([
                'status' => RequestStatus::Released,
                'released_cents' => $cents,
                'released_at' => now(),
                'proof_due_on' => BusinessDays::add($request->ends_on->max($today), ExpenseSetting::forCurrent()->proof_business_days)->toDateString(),
            ]);
            $this->step->record($request, $by, true);

            return $request;
        });

        Log::info('expenses.advance_released', ['request_id' => $request->id, 'employee_id' => $request->employee_id, 'released_cents' => $request->released_cents, 'by_user_id' => $by->userId, 'by_owner' => $by->isOwner]);
        $this->notifier->moved($request);

        return $request;
    }
}
