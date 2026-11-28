<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Http\Controllers\Panel;

use App\Modules\Recruitment\Actions\DecideRequisition;
use App\Modules\Recruitment\Actions\EnsureRecruitmentDefaults;
use App\Modules\Recruitment\Actions\RequestRequisitionChange;
use App\Modules\Recruitment\Http\Requests\DecideRequisitionRequest;
use App\Modules\Recruitment\Http\Requests\RequisitionChangeRequest;
use App\Modules\Recruitment\Models\Requisition;
use App\Modules\Recruitment\Support\RequisitionsPage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The requisitions the managers ask for: whoever sees recruitment reads the queue; whoever may approve requisitions answers
 * them, or send them back to the manager with what to change. Approving one opens the editor of its new vacancy for whoever manages vacancies. One of another company is a 404.
 */
final readonly class RequisitionController
{
    public function index(Request $request, RequisitionsPage $page, EnsureRecruitmentDefaults $defaults): Response
    {
        Gate::authorize('view-recruitment');
        $defaults->handle();

        return Inertia::render('recruitment/requisitions', [
            ...$page->show($request->string('tab')->toString(), $request->string('q')->trim()->limit(100, '')->toString()),
            'canDecide' => Gate::allows('approve-requisitions'),
            'canManage' => Gate::allows('manage-vacancies'),
        ]);
    }

    public function decide(DecideRequisitionRequest $request, mixed $tenant, string $requisition, DecideRequisition $decide): RedirectResponse
    {
        $vacancy = $decide->handle(Requisition::query()->findOrFail($requisition), $request->approves(), $request->note(), $request->userId(), $request->range());

        if ($vacancy === null) {
            Inertia::flash('toast', ['type' => 'success', 'message' => 'Requisición rechazada.']);

            return back();
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Requisición aprobada. Completa su vacante para publicarla.']);

        return Gate::allows('manage-vacancies')
            ? to_route('tenant.recruitment.vacancies.edit', ['tenant' => $request->route('tenant'), 'vacancy' => $vacancy->id])
            : back();
    }

    /** «Pedir un cambio al jefe»: the requisition goes back to its manager's portal with the note. */
    public function changes(RequisitionChangeRequest $request, mixed $tenant, string $requisition, RequestRequisitionChange $change): RedirectResponse
    {
        $change->handle(Requisition::query()->findOrFail($requisition), $request->note(), $request->userId());
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Le pedimos el cambio. La requisición vuelve a la cola cuando la mande de nuevo.']);

        return back();
    }
}
