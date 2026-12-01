<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Providers;

use App\Contracts\PendingWork;
use App\Modules\Expenses\Contracts\CfdiVerifier;
use App\Modules\Expenses\Contracts\ExpenseOverview;
use App\Modules\Expenses\Listeners\RerouteOnDeactivation;
use App\Modules\Expenses\Listeners\RerouteOnManagerChange;
use App\Modules\Expenses\Support\CompanyExpenseOverview;
use App\Modules\Expenses\Support\ExpensesPendingWork;
use App\Modules\Expenses\Support\ExpensesWorkerSection;
use App\Modules\Expenses\Support\NullCfdiVerifier;
use App\Modules\Expenses\Support\SatCfdiVerifier;
use App\Modules\Organization\Events\EmployeeDeactivated;
use App\Modules\Organization\Events\ManagerChanged;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

/**
 * Gastos: anticipos y reembolsos. Its panel routes live in routes/expenses.php, required from the company group in
 * routes/company.php, and the portal routes in routes/expenses-portal.php, required from routes/web.php. Contracts and
 * listeners are bound here as they appear.
 */
final class ExpensesServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->tag([ExpensesWorkerSection::class], 'worker.sections');
        $this->app->tag([ExpensesPendingWork::class], PendingWork::TAG);
        $this->app->bind(CfdiVerifier::class, config()->boolean('expenses.sat_enabled') ? SatCfdiVerifier::class : NullCfdiVerifier::class);
        $this->app->bind(ExpenseOverview::class, CompanyExpenseOverview::class);
    }

    public function boot(): void
    {
        Event::listen(ManagerChanged::class, RerouteOnManagerChange::class);
        Event::listen(EmployeeDeactivated::class, RerouteOnDeactivation::class);
    }
}
