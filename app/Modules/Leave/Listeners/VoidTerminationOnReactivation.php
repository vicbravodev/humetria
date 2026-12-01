<?php

declare(strict_types=1);

namespace App\Modules\Leave\Listeners;

use App\Modules\Leave\Actions\RestoreVoidedPeriods;
use App\Modules\Leave\Models\LeaveTermination;
use App\Modules\Leave\Support\PeriodWindow;
use App\Modules\Organization\Events\EmployeeReactivated;
use App\Modules\Tenancy\Contracts\Companies;
use Illuminate\Support\Facades\Log;

/**
 * When a person comes back: the days counted when they left, if RH had not settled them, no longer stand, and the periods
 * the departure voided (granted after the day they left) are given back with entries of the ledger: their balance is as it
 * was before the departure. A settled termination stays as it is, with its voids, and records the day they came back: the
 * anniversaries in between are not granted (criterio C-07).
 *
 * What the departure did to requests is not undone: the vacations it cancelled or shortened stay so (a decision, as for any
 * cancellation); their days already went back to the balance, and RH registers them again if they are still wanted.
 */
final readonly class VoidTerminationOnReactivation
{
    public function __construct(private Companies $companies, private RestoreVoidedPeriods $restore) {}

    public function handle(EmployeeReactivated $event): void
    {
        $this->companies->enter($event->tenantId);
        // A settled departure stays, and the day of the return closes the time away: its anniversaries are not granted.
        $returned = LeaveTermination::query()->where('employee_id', $event->employeeId)->whereNotNull('settled_at')->whereNull('voided_at')->whereNull('returned_on')
            ->where('terminated_on', '<=', PeriodWindow::today()->toDateString())->update(['returned_on' => PeriodWindow::today()->toDateString()]);

        if ($returned > 0) {
            Log::info('leave.departure_returned', ['employee_id' => $event->employeeId]);
        }

        $voided = LeaveTermination::query()->where('employee_id', $event->employeeId)->whereNull('settled_at')->whereNull('voided_at')->update(['voided_at' => now()]);

        if ($voided > 0) {
            $this->restore->handle($event->employeeId);
            Log::info('leave.termination_voided', ['employee_id' => $event->employeeId, 'terminations' => $voided]);
        }
    }
}
