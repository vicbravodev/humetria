<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Http\Controllers;

use App\Modules\Attendance\Actions\AllowCenterRules;
use App\Modules\Attendance\Actions\SaveCenterRules;
use App\Modules\Attendance\Exceptions\CenterRulesRefused;
use App\Modules\Attendance\Exceptions\WorkCenterNotAvailable;
use App\Modules\Attendance\Http\Requests\AllowCenterRulesRequest;
use App\Modules\Attendance\Http\Requests\CenterRulesRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/**
 * Rules by center (criterio 4.1): the owner lets the centers change them (zone, QR, tolerance and overtime); whoever
 * manages attendance sets a center's own. A center archived or of another company is a 404.
 */
final readonly class CenterRulesController
{
    public function allow(AllowCenterRulesRequest $request, AllowCenterRules $allow): RedirectResponse
    {
        $allow->handle($request->allowed());
        Inertia::flash('toast', ['type' => 'success', 'message' => $request->allowed()
            ? 'Tus centros ya pueden tener reglas propias: zona, QR, tolerancia y horas extra.'
            : 'Todos tus centros marcan con la política de la empresa. Sus reglas propias se guardan sin aplicar.']);

        return back();
    }

    public function update(CenterRulesRequest $request, SaveCenterRules $save, mixed $tenant, string $workCenter): RedirectResponse
    {
        try {
            $save->handle($workCenter, $request->outOfZone(), $request->qrOnsite(), $request->qrBreaks(), $request->reason(), $request->lateTolerance(), $request->requiresAuthorization(), $request->capHours());
        } catch (WorkCenterNotAvailable) {
            abort(404);
        } catch (CenterRulesRefused $refused) {
            throw ValidationException::withMessages([$refused->field => $refused->getMessage()]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Reglas del centro guardadas. Aplican desde la siguiente marca.']);

        return back();
    }
}
