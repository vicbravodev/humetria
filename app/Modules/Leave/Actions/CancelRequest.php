<?php

declare(strict_types=1);

namespace App\Modules\Leave\Actions;

use App\Actions\RecordAudit;
use App\Modules\Leave\Enums\EntryKind;
use App\Modules\Leave\Enums\RequestStatus;
use App\Modules\Leave\Events\AbsenceChanged;
use App\Modules\Leave\Exceptions\AlreadyDecided;
use App\Modules\Leave\Models\LeaveEntry;
use App\Modules\Leave\Models\LeaveRequest;
use App\Modules\Leave\Models\LeaveTermination;
use App\Modules\Leave\Support\Decider;
use App\Modules\Leave\Support\EmployeeLock;
use App\Modules\Leave\Support\PeriodWindow;
use App\Modules\Leave\Support\RequestNotifier;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Cancels a request. The person cancels their own while it waits, or once approved until the day before it starts; RH
 * cancels any that holds its dates, enjoyed ones too: that is how RH corrects (criterios C-05 and C-18), and it is audited.
 * The days it still holds go back to the same periods and tranches as new entries of the ledger: what it charged, less what
 * a departure already gave back when it shortened it. Nothing is erased.
 */
final readonly class CancelRequest
{
    public function __construct(private RecordAudit $audit, private RequestNotifier $notifier) {}

    /**
     * Whether the person who asked may still cancel it: while it waits, or once approved until the day before it starts.
     */
    public static function openToRequester(LeaveRequest $request): bool
    {
        return $request->status === RequestStatus::Requested
            || ($request->status === RequestStatus::Approved && $request->starts_on->toDateString() > PeriodWindow::today()->toDateString());
    }

    /**
     * What a request still holds of each period and tranche, in days: its charges less what a departure already gave back
     * when it shortened it. Only what it holds: a period and tranche it took nothing from, or got all back, is not here.
     *
     * @return list<array{entry: LeaveEntry, days: int}> one entry of that period and tranche, and the days it holds
     */
    public static function held(string $requestId): array
    {
        $held = [];

        foreach (LeaveEntry::query()->where('leave_request_id', $requestId)->whereIn('kind', [EntryKind::Taken, EntryKind::Adjustment])->get() as $entry) {
            $key = ($entry->leave_entitlement_id ?? '').'|'.$entry->tranche->value;
            $held[$key] = ['entry' => $entry, 'days' => ($held[$key]['days'] ?? 0) - $entry->days];
        }

        return array_values(array_filter($held, fn (array $line): bool => $line['days'] > 0));
    }

    /**
     * @throws AlreadyDecided when it is no longer theirs to cancel, or it belongs to a relationship whose days were settled; nothing changes
     * @throws ModelNotFoundException<LeaveRequest> when it is not theirs
     */
    public function handle(string $requestId, Decider $by): LeaveRequest
    {
        [$request, $returned] = DB::transaction(function () use ($requestId, $by): array {
            $employeeId = LeaveRequest::query()->when(! $by->isHr, fn ($query) => $query->where('employee_id', $by->employeeId))->findOrFail($requestId, ['id', 'employee_id'])->employee_id;
            // The lock of the person, then the row: every change of a request takes them in that order.
            EmployeeLock::of($employeeId);
            $request = LeaveRequest::query()->lockForUpdate()->findOrFail($requestId);
            $was = $request->status;

            $theirs = $by->isHr ? in_array($was, RequestStatus::live(), true) : self::openToRequester($request);

            // The days of a relationship already settled were paid off: given back now, nobody could ever use them.
            $settled = self::held($request->id) !== [] && LeaveTermination::query()->where('employee_id', $request->employee_id)->whereNotNull('settled_at')->whereNull('voided_at')
                ->where('terminated_on', '>=', $request->starts_on->toDateString())->exists();

            if (! $theirs || $settled) {
                throw new AlreadyDecided;
            }

            $returned = 0;

            foreach (self::held($request->id) as ['entry' => $charge, 'days' => $days]) {
                ExpireExtraDays::ifLapsed(LeaveEntry::query()->create([
                    'tenant_id' => $charge->tenant_id, 'employee_id' => $charge->employee_id, 'leave_entitlement_id' => $charge->leave_entitlement_id, 'kind' => EntryKind::Adjustment,
                    'tranche' => $charge->tranche, 'days' => $days, 'leave_request_id' => $request->id, 'recorded_by' => $by->userId,
                ]));
                $returned += $days;
            }

            $request->update(['status' => RequestStatus::Cancelled, 'cancelled_at' => now()]);

            if ($was !== RequestStatus::Requested) {
                event(new AbsenceChanged($request->id, $request->employee_id, $request->starts_on->toDateString(), $request->ends_on->toDateString()));
            }

            if ($by->isHr) {
                $this->audit->handle('leave.request_cancelled', $request, ['employee_id' => $request->employee_id, 'was' => $was->value, 'days_returned' => $returned]);
            }

            return [$request, $returned];
        });

        Log::info('leave.request_cancelled', ['request_id' => $request->id, 'employee_id' => $request->employee_id, 'by_hr' => $by->isHr, 'days_returned' => $returned]);
        $this->notifier->cancelled($request, $by);

        return $request;
    }
}
