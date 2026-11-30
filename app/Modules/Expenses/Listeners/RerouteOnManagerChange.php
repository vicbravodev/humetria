<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Listeners;

use App\Modules\Expenses\Actions\RouteRequests;
use App\Modules\Organization\Events\ManagerChanged;
use App\Modules\Tenancy\Contracts\Companies;

/**
 * When a person's manager changes, what of theirs waited for a manager who no longer answers for them goes right away to
 * whoever does, not at the next daily run. Only in a company that uses Gastos.
 */
final readonly class RerouteOnManagerChange
{
    public function __construct(private Companies $companies, private RouteRequests $route) {}

    public function handle(ManagerChanged $event): void
    {
        if (! $this->companies->enter($event->tenantId)->stopped('expenses')) {
            $this->route->reroute(employeeId: $event->employeeId);
        }
    }
}
