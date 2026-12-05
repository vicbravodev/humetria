<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Http\Controllers;

use App\Modules\Attendance\Actions\DecideOvertime;
use App\Modules\Attendance\Enums\OvertimeVerdict;
use App\Modules\Attendance\Exceptions\OwnRecordRefused;
use App\Modules\Attendance\Http\Requests\DecideOvertimeRequest;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

/**
 * RH authorizes, or not, days with overtime (criterio 2.10): one or the selected ones, with a reason. Owner and hr; a person
 * of another company is a 404. A day that changed since RH read it, or that is their own, is left and said apart.
 */
final readonly class OvertimeController
{
    public const string CHANGED = 'El día cambió, revísalo otra vez';

    public function decide(DecideOvertimeRequest $request, DecideOvertime $decide): RedirectResponse
    {
        $verdict = $request->verdict();
        $outcome = $decide->handle($request->days(), $verdict, $request->reason(), ($request->user() ?? abort(401))->id);

        if ($outcome->decided === 0 && $outcome->own + $outcome->changed === 1) {
            Inertia::flash('toast', ['type' => 'error', 'message' => $outcome->own === 1 ? OwnRecordRefused::MESSAGE : self::CHANGED]);

            return back();
        }

        $said = array_filter([
            $outcome->decided === 0 ? '' : ($verdict === OvertimeVerdict::Authorized
                ? trans_choice('{1} Autorizaste :count día de horas extra.|[2,*] Autorizaste :count días de horas extra.', $outcome->decided)
                : trans_choice('{1} Marcaste :count día de horas extra como no autorizado.|[2,*] Marcaste :count días de horas extra como no autorizados.', $outcome->decided)),
            $outcome->changed === 0 ? '' : trans_choice('{1} :count cambió desde que abriste la lista: revísalo otra vez.|[2,*] :count cambiaron desde que abriste la lista: revísalos otra vez.', $outcome->changed),
            $outcome->own === 0 ? '' : trans_choice('{1} :count es tuyo: lo decide otra persona de Recursos Humanos o el dueño.|[2,*] :count son tuyos: los decide otra persona de Recursos Humanos o el dueño.', $outcome->own),
        ]);

        Inertia::flash('toast', ['type' => $outcome->decided > 0 ? 'success' : 'error', 'message' => implode(' ', $said)]);

        return back();
    }
}
