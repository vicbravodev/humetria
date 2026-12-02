<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Http\Controllers;

use App\Modules\Attendance\Actions\SavePersonCenters;
use App\Modules\Attendance\Exceptions\OwnRecordRefused;
use App\Modules\Attendance\Exceptions\PersonCentersRefused;
use App\Modules\Attendance\Http\Requests\PersonCentersRequest;
use App\Modules\Organization\Contracts\Roster;
use App\Modules\Tenancy\Contracts\WorkCenters;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/** «También marca en» (criterio 4.2): the centers a person may also mark in. A person of another company is a 404. */
final readonly class PersonCentersController
{
    public function __construct(private Roster $roster, private WorkCenters $workCenters) {}

    public function __invoke(PersonCentersRequest $request, SavePersonCenters $save, mixed $tenant, string $employee): RedirectResponse
    {
        $person = $this->roster->find($employee) ?? abort(404);
        $centers = $request->centers();

        try {
            $save->handle($person, $centers, ($request->user() ?? abort(401))->id);
        } catch (PersonCentersRefused $refused) {
            throw ValidationException::withMessages(['centers' => $refused->getMessage()]);
        } catch (OwnRecordRefused) {
            Inertia::flash('toast', ['type' => 'error', 'message' => OwnRecordRefused::MESSAGE]);

            return back();
        }

        $base = $this->workCenters->findActive($person->workCenterId)->name ?? 'su centro';
        $count = count($centers);
        Inertia::flash('toast', ['type' => 'success', 'message' => match ($count) {
            0 => "{$person->name} ya marca solo en {$base}.",
            1 => "{$person->name} ya puede marcar en 1 centro además de {$base}.",
            default => "{$person->name} ya puede marcar en {$count} centros además de {$base}.",
        }]);

        return back();
    }
}
