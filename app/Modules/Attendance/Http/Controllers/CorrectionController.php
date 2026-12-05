<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Http\Controllers;

use App\Modules\Attendance\Actions\ResolveCorrection;
use App\Modules\Attendance\Exceptions\CorrectionRejected;
use App\Modules\Attendance\Exceptions\OwnRecordRefused;
use App\Modules\Attendance\Http\Requests\ResolveCorrectionRequest;
use App\Modules\Attendance\Support\CorrectionPages;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * RH's queue of the people's requests to correct their record (criterio 5.4), in four tabs: the requests waiting, approved and
 * rejected, and the marks made without a connection to verify (`offline`) and the deliveries not accepted (`not_accepted`,
 * read-only; those are resolved by OfflineMarkController). Owner, hr and viewer read it; owner and hr approve or reject, one request or those of a day at once. A request of another company is a 404, as is any of it for a union.
 */
final readonly class CorrectionController
{
    private const array REFUSED = [
        'already_resolved' => 'Esta solicitud ya se resolvió.',
        'sequence_invalid' => 'Con esa hora el día queda en desorden (una salida antes de su entrada o una entrada con otra abierta). Rechaza la solicitud o pide a la persona otra hora.',
        'mark_changed' => 'La marca ya se corrigió desde que se pidió. Rechaza la solicitud o pide a la persona que la revise.',
    ];

    public function index(Request $request, CorrectionPages $pages): Response
    {
        Gate::authorize('view-attendance');

        return Inertia::render('attendance/corrections', $pages->index(
            $request->string('status')->toString(),
            $request->string('q')->trim()->toString(),
            $request->string('request')->toString(),
            $request->string('flags')->toString(),
        ));
    }

    public function resolve(ResolveCorrectionRequest $request, ResolveCorrection $resolve): RedirectResponse
    {
        $decisions = $request->decisions();

        try {
            $resolve->handle($decisions, ($request->user() ?? abort(401))->id, $request->note());
            Inertia::flash('toast', ['type' => 'success', 'message' => self::done($decisions)]);
        } catch (CorrectionRejected $refused) {
            Inertia::flash('toast', ['type' => 'error', 'message' => self::REFUSED[$refused->reason] ?? 'No se pudo resolver la solicitud.']);
        } catch (OwnRecordRefused) {
            Inertia::flash('toast', ['type' => 'error', 'message' => OwnRecordRefused::MESSAGE]);
        }

        return back();
    }

    /**
     * @param  array<string, bool>  $decisions
     */
    private static function done(array $decisions): string
    {
        $one = count($decisions) === 1;

        if (! in_array(false, $decisions, true)) {
            return $one ? 'Solicitud aprobada. La marca quedó corregida.' : 'Solicitudes aprobadas. Las marcas quedaron corregidas.';
        }

        if (in_array(true, $decisions, true)) {
            return 'Día resuelto. La persona verá tu nota.';
        }

        return $one ? 'Solicitud rechazada. La persona verá tu nota.' : 'Solicitudes rechazadas. La persona verá tu nota.';
    }
}
