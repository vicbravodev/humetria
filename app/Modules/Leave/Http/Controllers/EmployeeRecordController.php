<?php

declare(strict_types=1);

namespace App\Modules\Leave\Http\Controllers;

use App\Modules\Leave\Actions\AdjustBalance;
use App\Modules\Leave\Actions\ConfirmStartDate;
use App\Modules\Leave\Actions\SettleTermination;
use App\Modules\Leave\Exceptions\AlreadyDecided;
use App\Modules\Leave\Exceptions\PersonWorksHere;
use App\Modules\Leave\Http\Requests\AdjustmentRequest;
use App\Modules\Leave\Http\Requests\ConfirmStartDateRequest;
use App\Modules\Leave\Http\Requests\SettleRequest;
use App\Modules\Leave\Models\LeaveEntitlement;
use App\Modules\Leave\Models\LeaveTermination;
use App\Modules\Leave\Support\LeaveDefaults;
use App\Modules\Leave\Support\RecordPages;
use App\Modules\Organization\Contracts\Roster;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The record of one person: owner, hr and viewer read it, whoever left included. A person that is not of the company, or
 * does not exist, is a 404.
 */
final readonly class EmployeeRecordController
{
    public function show(mixed $tenant, string $employee, Roster $roster, LeaveDefaults $defaults, RecordPages $pages): Response
    {
        Gate::authorize('view-vacations');
        $defaults->ensure();
        $person = $roster->find($employee) ?? abort(404);

        return Inertia::render('leave/employee', $pages->show($person, Gate::allows('manage-vacations')));
    }

    /**
     * RH corrects a tranche of one period of the person, with its note. A period that is not the person's is a 404.
     */
    public function adjust(AdjustmentRequest $request, mixed $tenant, string $employee, Roster $roster, AdjustBalance $adjust): RedirectResponse
    {
        $roster->find($employee) ?? abort(404);
        $period = LeaveEntitlement::query()->where('employee_id', $employee)->findOrFail($request->periodId());
        $adjust->handle($period->id, $request->tranche(), $request->days(), $request->note(), $request->userId());
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Ajuste registrado.']);

        return back();
    }

    /**
     * RH settles the days of a person who left: what is left of each period goes out of the ledger, once.
     */
    public function settle(SettleRequest $request, mixed $tenant, string $termination, SettleTermination $settle): RedirectResponse
    {
        try {
            $record = LeaveTermination::query()->findOrFail($termination);
            $difference = SettleTermination::differenceOf($record);
            $settle->handle($termination, $request->userId());
            Inertia::flash('toast', $difference === 0
                ? ['type' => 'success', 'message' => 'Vacaciones marcadas como pagadas.']
                : ['type' => 'warning', 'message' => 'Se marcó como pagado el saldo de hoy ('.($record->pending_days + $difference)." días), pero la baja había registrado {$record->pending_days}: revisa el estado de cuenta."]);
        } catch (PersonWorksHere) {
            Inertia::flash('toast', ['type' => 'error', 'message' => 'Esta persona está activa: sus vacaciones no se marcan como pagadas.']);
        } catch (AlreadyDecided) {
            Inertia::flash('toast', ['type' => 'error', 'message' => 'Estas vacaciones ya estaban pagadas o la baja se canceló.']);
        }

        return back();
    }

    /**
     * RH confirms a corrected start date: the periods take the year that date gives them. One of another company is a 404.
     */
    public function confirmStartDate(ConfirmStartDateRequest $request, mixed $tenant, string $review, ConfirmStartDate $confirm): RedirectResponse
    {
        $moved = $confirm->handle($review, $request->userId());
        Inertia::flash('toast', ['type' => 'success', 'message' => $moved === 0 ? 'Fecha confirmada.' : 'Fecha confirmada: reacomodamos '.($moved === 1 ? '1 periodo.' : "{$moved} periodos.")]);

        return back();
    }
}
