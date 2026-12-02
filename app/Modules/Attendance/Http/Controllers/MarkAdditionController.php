<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Http\Controllers;

use App\Modules\Attendance\Actions\AddMarkDirectly;
use App\Modules\Attendance\Exceptions\CorrectionRejected;
use App\Modules\Attendance\Exceptions\OwnRecordRefused;
use App\Modules\Attendance\Http\Requests\AddMarkRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use InvalidArgumentException;

/** Owner and hr add a mark a person forgot, with no request first. A person of another company is a 404. */
final readonly class MarkAdditionController
{
    private const array REFUSED = [
        'sequence_invalid' => 'Con esa hora el día queda en desorden: la salida sería antes de su entrada o con otra jornada abierta. Revisa la hora y el día.',
        'future_time' => 'Esa hora aún no llega. Revisa la hora y el día.',
    ];

    public function __invoke(AddMarkRequest $request, mixed $tenant, string $employee, AddMarkDirectly $add): RedirectResponse
    {
        try {
            $add->handle($employee, $request->type(), $request->at(), $request->note(), ($request->user() ?? abort(401))->id);
            Inertia::flash('toast', ['type' => 'success', 'message' => 'Marca agregada. Queda en la bitácora a tu nombre, con tu nota.']);
        } catch (CorrectionRejected $refused) {
            // Beside the time, where the panel can say it while RH corrects it.
            throw ValidationException::withMessages(['at' => self::REFUSED[$refused->reason] ?? 'No se pudo agregar la marca.']);
        } catch (OwnRecordRefused) {
            Inertia::flash('toast', ['type' => 'error', 'message' => OwnRecordRefused::MESSAGE]);
        } catch (InvalidArgumentException) {
            abort(404);
        }

        return back();
    }
}
