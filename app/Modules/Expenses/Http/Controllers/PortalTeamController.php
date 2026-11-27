<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Expenses\Actions\DecideAsManager;
use App\Modules\Expenses\Exceptions\AlreadyDecided;
use App\Modules\Expenses\Http\Requests\PortalDecisionRequest;
use App\Modules\Expenses\Support\Decider;
use App\Modules\Expenses\Support\PortalTeamPages;
use App\Modules\Expenses\Support\PortalVisitor;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * A manager answers, from their own pages, the requests of their team that wait for them. The session says who they are: a
 * request that never was theirs to answer does not exist.
 */
final class PortalTeamController extends Controller
{
    public function show(string $tenant, PortalVisitor $visitor, PortalTeamPages $pages): Response
    {
        $person = $visitor->current();

        return Inertia::render('expenses/portal-team', [
            'slug' => $tenant,
            'company' => $person->companyName,
            'ownExpenses' => $visitor->keeps($person),
            'requests' => $pages->requests($person->employeeId),
        ]);
    }

    public function approve(string $tenant, string $request, PortalVisitor $visitor, DecideAsManager $decide): RedirectResponse
    {
        return $this->answer($tenant, $request, true, null, $visitor, $decide);
    }

    public function reject(string $tenant, string $request, PortalDecisionRequest $decision, PortalVisitor $visitor, DecideAsManager $decide): RedirectResponse
    {
        return $this->answer($tenant, $request, false, $decision->string('reason')->toString(), $visitor, $decide);
    }

    /** One answer wins: a late one is told so and changes nothing. */
    private function answer(string $tenant, string $requestId, bool $approve, ?string $reason, PortalVisitor $visitor, DecideAsManager $decide): RedirectResponse
    {
        try {
            $decide->handle($requestId, $approve, Decider::manager($visitor->current()->employeeId), $reason);
            Inertia::flash('toast', ['type' => 'success', 'message' => $approve ? 'Solicitud aprobada.' : 'Solicitud rechazada.']);
        } catch (AlreadyDecided) {
            Inertia::flash('toast', ['type' => 'error', 'message' => 'Ya se resolvió.']);
        }

        return to_route('portal.expenses.team.show', $tenant);
    }
}
