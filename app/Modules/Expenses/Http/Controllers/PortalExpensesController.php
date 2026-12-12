<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Expenses\Actions\SubmitRequest;
use App\Modules\Expenses\Exceptions\RequestRefused;
use App\Modules\Expenses\Http\Requests\PortalExpenseRequest;
use App\Modules\Expenses\Support\DraftPages;
use App\Modules\Expenses\Support\PortalPages;
use App\Modules\Expenses\Support\PortalVisitor;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * «Mis gastos» in the person's pages: what they keep to ask for later and what they asked for, one request at a time,
 * whatever their center, and asking for an advance where their center has Gastos on. The session says who they are, and only ever shows, and acts on, what is of
 * that person.
 */
final class PortalExpensesController extends Controller
{
    public function show(string $tenant, PortalVisitor $visitor, PortalPages $pages): Response
    {
        $person = $visitor->current();

        return Inertia::render('expenses/portal', [
            'slug' => $tenant,
            'company' => $person->companyName,
            'canAsk' => $visitor->asks($person),
            ...$pages->index($person->employeeId),
            // What they keep to ask for later («Por enviar», plan §7): 50 at most (ExpenseDraft::MOST_PENDING), never paged.
            'pending' => DraftPages::pendingOf($person->employeeId)['data'],
            // The advances being proven: where an expense kept may go («Pasar al anticipo»).
            'openAdvances' => PortalPages::openAdvances($person->employeeId),
        ]);
    }

    public function request(string $tenant, string $request, PortalVisitor $visitor, PortalPages $pages): Response
    {
        $person = $visitor->current();

        return Inertia::render('expenses/portal-request', ['slug' => $tenant, 'company' => $person->companyName, ...$pages->request($person->employeeId, $request)]);
    }

    /** Asking for something new needs Gastos on in the person's center: elsewhere it is a 404. */
    public function store(string $tenant, PortalExpenseRequest $request, PortalVisitor $visitor, SubmitRequest $submit): RedirectResponse
    {
        $person = $visitor->current();
        abort_unless($visitor->asks($person), 404);

        try {
            $submit->handle($request->draft($person->employeeId));
        } catch (RequestRefused $refused) {
            throw PortalExpenseRequest::refusal($refused);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Enviamos su solicitud. Le avisaremos cuando la respondan.']);

        return to_route('portal.expenses.show', $tenant);
    }
}
