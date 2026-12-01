<?php

declare(strict_types=1);

namespace App\Modules\Leave\Providers;

use App\Contracts\PendingWork;
use App\Modules\Leave\Contracts\Absences;
use App\Modules\Leave\Contracts\LeaveActivity;
use App\Modules\Leave\Contracts\PendingRequests;
use App\Modules\Leave\Contracts\VacationTerms;
use App\Modules\Leave\Listeners\CloseOnDeactivation;
use App\Modules\Leave\Listeners\GrantOnHire;
use App\Modules\Leave\Listeners\MailUndeliveredNotice;
use App\Modules\Leave\Listeners\ReassignOnManagerChange;
use App\Modules\Leave\Listeners\VoidTerminationOnReactivation;
use App\Modules\Leave\Support\CompanyAbsences;
use App\Modules\Leave\Support\CompanyLeaveActivity;
use App\Modules\Leave\Support\CompanyPendingRequests;
use App\Modules\Leave\Support\PolicyVacationTerms;
use App\Modules\Leave\Support\VacationsPendingWork;
use App\Modules\Leave\Support\VacationsWorkerSection;
use App\Modules\Organization\Events\EmployeeCreated;
use App\Modules\Organization\Events\EmployeeDeactivated;
use App\Modules\Organization\Events\EmployeeReactivated;
use App\Modules\Organization\Events\EmployeeStartDateChanged;
use App\Modules\Organization\Events\ManagerChanged;
use App\Modules\WorkerAccess\Events\PortalNoticeUndelivered;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

/**
 * Vacaciones. Its panel routes live in routes/leave.php, required from the company group in routes/company.php, and the
 * portal routes in routes/leave-portal.php, required from routes/web.php. Contracts and listeners are bound here as they
 * appear.
 */
final class LeaveServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->tag([VacationsWorkerSection::class], 'worker.sections');
        $this->app->tag([VacationsPendingWork::class], PendingWork::TAG);
        $this->app->bind(Absences::class, CompanyAbsences::class);
        $this->app->bind(VacationTerms::class, PolicyVacationTerms::class);
        $this->app->bind(PendingRequests::class, CompanyPendingRequests::class);
        $this->app->bind(LeaveActivity::class, CompanyLeaveActivity::class);
    }

    public function boot(): void
    {
        Event::listen(EmployeeDeactivated::class, CloseOnDeactivation::class);
        Event::listen(EmployeeReactivated::class, VoidTerminationOnReactivation::class);
        Event::listen(ManagerChanged::class, ReassignOnManagerChange::class);
        Event::listen(PortalNoticeUndelivered::class, MailUndeliveredNotice::class);
        Event::listen([EmployeeCreated::class, EmployeeReactivated::class, EmployeeStartDateChanged::class], GrantOnHire::class);
    }
}
