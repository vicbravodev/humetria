<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Expenses\Actions\RejectRequest;
use App\Modules\Expenses\Actions\ReleaseAdvance;
use App\Modules\Expenses\Exceptions\AlreadyDecided;
use App\Modules\Expenses\Http\Requests\AccountingDecisionRequest;
use App\Modules\Expenses\Support\Decider;
use App\Modules\Expenses\Support\RequestPages;
use App\Modules\Tenancy\Contracts\CurrentTenant;
use App\Modules\Tenancy\Contracts\MemberLookup;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The panel's requests of Gastos: whoever views expenses reads them; accounting, or the owner in its place, releases or
 * rejects a whole advance. A request of another company is a 404.
 */
final class RequestsController extends Controller
{
    public function index(Request $request, RequestPages $pages): Response
    {
        return Inertia::render('expenses/requests', $pages->index($request->string('tab')->toString(), $request->string('q')->trim()->limit(100, '')->toString()));
    }

    public function show(Request $request, mixed $tenant, string $expenseRequest, RequestPages $pages): Response
    {
        return Inertia::render('expenses/request', $pages->show($expenseRequest, $request->user()->id ?? abort(403), Gate::allows('approve-expenses-accounting')));
    }

    public function release(AccountingDecisionRequest $request, mixed $tenant, string $expenseRequest, ReleaseAdvance $release, CurrentTenant $company, MemberLookup $members): RedirectResponse
    {
        return $this->answer($expenseRequest, 'Anticipo liberado.', fn (Decider $by) => $release->handle($expenseRequest, $by), $request, $tenant, $company, $members);
    }

    public function reject(AccountingDecisionRequest $request, mixed $tenant, string $expenseRequest, RejectRequest $reject, CurrentTenant $company, MemberLookup $members): RedirectResponse
    {
        return $this->answer($expenseRequest, 'Solicitud rechazada.', fn (Decider $by) => $reject->handle($expenseRequest, $by, $request->string('reason')->toString()), $request, $tenant, $company, $members);
    }

    /**
     * The owner decides in place of accounting (audited as such); anyone else as accounting. One answer wins: a late one is
     * told so and changes nothing.
     *
     * @param  callable(Decider): mixed  $decide
     */
    private function answer(string $requestId, string $done, callable $decide, AccountingDecisionRequest $request, mixed $tenant, CurrentTenant $company, MemberLookup $members): RedirectResponse
    {
        $userId = $request->userId();

        try {
            $decide($members->isOwner($company->id(), $userId) ? Decider::owner($userId) : Decider::accountant($userId));
            Inertia::flash('toast', ['type' => 'success', 'message' => $done]);
        } catch (AlreadyDecided) {
            Inertia::flash('toast', ['type' => 'error', 'message' => 'Ya se resolvió.']);
        }

        return to_route('tenant.expenses.requests.show', [$tenant, $requestId]);
    }
}
