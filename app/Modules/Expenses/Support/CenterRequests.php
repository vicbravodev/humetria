<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Support;

use App\Modules\Expenses\Enums\RequestStatus;
use App\Modules\Expenses\Models\ExpenseRequest;
use App\Modules\Organization\Contracts\Roster;
use App\Modules\Organization\Data\RosterEntry;

/**
 * The requests of a work center: those of the people who are in it now, deactivated ones included (a request keeps no
 * center of its own, so whoever moved counts in the center they are in today). Read through the roster, never a join.
 */
final readonly class CenterRequests
{
    public function __construct(private Roster $roster) {}

    /**
     * How many requests are still open (RequestStatus::open) in each center: a center with none is there with 0.
     *
     * @param  list<string>  $workCenterIds
     * @return array<string, int>
     */
    public function openIn(array $workCenterIds): array
    {
        $byPerson = ExpenseRequest::query()->whereIn('status', RequestStatus::open())->toBase()
            ->select('employee_id')->selectRaw('count(*) as total')->groupBy('employee_id')->pluck('total', 'employee_id')->all();
        $people = $this->roster->findMany(array_values(array_filter(array_keys($byPerson), is_string(...))));
        $counts = array_fill_keys($workCenterIds, 0);

        foreach ($byPerson as $employeeId => $total) {
            $center = ($people[$employeeId] ?? null)?->workCenterId;

            if ($center !== null && isset($counts[$center]) && is_int($total)) {
                $counts[$center] += $total;
            }
        }

        return $counts;
    }

    /**
     * The people of a center who ever asked for something: to narrow the requests of the panel to that center.
     *
     * @return list<string>
     */
    public function askersIn(string $workCenterId): array
    {
        $askers = array_values(array_filter(ExpenseRequest::query()->distinct()->pluck('employee_id')->all(), is_string(...)));

        return array_keys(array_filter($this->roster->findMany($askers), fn (RosterEntry $person): bool => $person->workCenterId === $workCenterId));
    }
}
