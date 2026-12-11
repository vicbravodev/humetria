<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Http\Controllers;

use App\Modules\Attendance\Support\UpcomingDays;
use App\Modules\Organization\Contracts\Roster;
use App\Modules\Tenancy\Contracts\Timezones;
use App\Modules\WorkerAccess\Contracts\WorkerApp;
use Illuminate\Http\JsonResponse;
use LogicException;

/**
 * The schedule of the next days from the app (contract docs/api/jornada.md §6): today and the six days after it of the person
 * of the session, at the clock of their center, so the phone reminds them to mark. Nothing to ask: the person is the session's.
 */
final readonly class AppScheduleController
{
    public function __construct(private WorkerApp $app, private Roster $roster, private Timezones $timezones) {}

    public function show(UpcomingDays $upcoming): JsonResponse
    {
        $employeeId = $this->app->current()->employeeId ?? throw new LogicException('This route takes no session of the app.');
        $person = $this->roster->find($employeeId) ?? abort(404);
        $timezone = $this->timezones->forCenter($person->workCenterId);

        return response()->json(['timezone' => $timezone, 'days' => $upcoming->of($person, $timezone)])->header('Cache-Control', 'no-store, private');
    }
}
