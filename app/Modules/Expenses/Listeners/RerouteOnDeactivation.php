<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Listeners;

use App\Modules\Expenses\Actions\RouteRequests;
use App\Modules\Organization\Events\EmployeeDeactivated;
use App\Modules\Tenancy\Contracts\Companies;

/**
 * When a person leaves, what waited for their answer goes right away to the next manager up, or to accounting, not at the
 * next daily run. Only in a company that uses Gastos.
 */
final readonly class RerouteOnDeactivation
{
    public function __construct(private Companies $companies, private RouteRequests $route) {}

    public function handle(EmployeeDeactivated $event): void
    {
        if (! $this->companies->enter($event->tenantId)->stopped('expenses')) {
            $this->route->reroute(approverId: $event->employeeId);
        }
    }
}
