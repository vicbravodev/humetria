<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Expenses\Actions\AcceptUpToCap;
use App\Modules\Expenses\Actions\ConfirmReturn;
use App\Modules\Expenses\Actions\FindInvoice;
use App\Modules\Expenses\Actions\MarkPaid;
use App\Modules\Expenses\Actions\RejectRequest;
use App\Modules\Expenses\Actions\ReleaseAdvance;
use App\Modules\Expenses\Actions\ResolveOverdue;
use App\Modules\Expenses\Actions\ReviewLine;
use App\Modules\Expenses\Actions\UndoPayment;
use App\Modules\Expenses\Actions\UndoReceiptReview;
use App\Modules\Expenses\Actions\UndoRejection;
use App\Modules\Expenses\Actions\UndoRelease;
use App\Modules\Expenses\Actions\UndoReturn;
use App\Modules\Expenses\Data\Decider;
use App\Modules\Expenses\Enums\OverdueResolution;
use App\Modules\Expenses\Exceptions\AlreadyDecided;
use App\Modules\Expenses\Http\Requests\AccountingDecisionRequest;
use App\Modules\Expenses\Http\Requests\InvoiceLookupRequest;
use App\Modules\Expenses\Models\ExpenseLine;
use App\Modules\Expenses\Support\RequestPages;
use App\Modules\Tenancy\Contracts\CurrentTenant;
use App\Modules\Tenancy\Contracts\MemberLookup;
use App\Support\Mxn;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The panel's requests of Gastos: whoever views expenses reads them; accounting, or the owner in its place, releases or
 * rejects a whole advance, reviews its receipts one by one, confirms the return of what was left over of an advance,
 * records how an overdue advance was resolved and marks a reimbursement paid, and undoes some of those decisions with their
 * reason (C-29), never telling the person. A request of another company, or
 * a receipt of another request, is a 404.
 */
final class RequestsController extends Controller
{
    public function index(Request $request, RequestPages $pages): Response
    {
        return Inertia::render('expenses/requests', [
            ...$pages->index($request->string('tab')->toString(), $request->string('q')->trim()->limit(100, '')->toString(), $request->string('center')->toString()),
            // «Buscar factura por folio»: for whoever looks invoices up (accounting, or the owner who holds it).
            'canFindInvoice' => Gate::allows('approve-expenses-accounting'),
        ]);
    }

    public function show(Request $request, mixed $tenant, string $expenseRequest, RequestPages $pages): Response
    {
        return Inertia::render('expenses/request', $pages->show($expenseRequest, $request->user()->id ?? abort(403), Gate::allows('approve-expenses-accounting')));
    }

    /** Who has an invoice of the company, by its folio fiscal (C-08): asked in the background, so the list keeps its place. */
    public function lookup(InvoiceLookupRequest $request, FindInvoice $find): JsonResponse
    {
        return response()->json($find->handle($request->folioUuid()));
    }

    public function release(AccountingDecisionRequest $request, mixed $tenant, string $expenseRequest, ReleaseAdvance $release, CurrentTenant $company, MemberLookup $members): RedirectResponse
    {
        return $this->answer($expenseRequest, 'Anticipo liberado.', fn (Decider $by) => $release->handle($expenseRequest, $by, $request->releasedCents()), $request, $tenant, $company, $members);
    }

    public function undoRelease(AccountingDecisionRequest $request, mixed $tenant, string $expenseRequest, UndoRelease $undo, CurrentTenant $company, MemberLookup $members): RedirectResponse
    {
        return $this->answer($expenseRequest, 'Entrega deshecha: el anticipo vuelve a contabilidad.', fn (Decider $by) => $undo->handle($expenseRequest, $by, $request->string('reason')->toString()), $request, $tenant, $company, $members);
    }

    public function reject(AccountingDecisionRequest $request, mixed $tenant, string $expenseRequest, RejectRequest $reject, CurrentTenant $company, MemberLookup $members): RedirectResponse
    {
        return $this->answer($expenseRequest, 'Solicitud rechazada.', fn (Decider $by) => $reject->handle($expenseRequest, $by, $request->string('reason')->toString()), $request, $tenant, $company, $members);
    }

    public function undoReject(AccountingDecisionRequest $request, mixed $tenant, string $expenseRequest, UndoRejection $undo, CurrentTenant $company, MemberLookup $members): RedirectResponse
    {
        return $this->answer($expenseRequest, 'Rechazo deshecho: el anticipo vuelve a contabilidad.', fn (Decider $by) => $undo->handle($expenseRequest, $by, $request->string('reason')->toString()), $request, $tenant, $company, $members);
    }

    public function accept(AccountingDecisionRequest $request, mixed $tenant, string $expenseRequest, string $line, ReviewLine $review, CurrentTenant $company, MemberLookup $members): RedirectResponse
    {
        self::lineOf($expenseRequest, $line);

        return $this->answer($expenseRequest, 'Comprobante aceptado.', fn (Decider $by) => $review->handle($line, true, $by, null), $request, $tenant, $company, $members);
    }

    /** For its cap: the toast says what was recognized, as the decision is the amount. */
    public function acceptUpToCap(AccountingDecisionRequest $request, mixed $tenant, string $expenseRequest, string $line, AcceptUpToCap $accept, CurrentTenant $company, MemberLookup $members): RedirectResponse
    {
        self::lineOf($expenseRequest, $line);
        $accepted = null;
        $redirect = $this->answer($expenseRequest, '', function (Decider $by) use ($accept, $line, &$accepted): void {
            $accepted = $accept->handle($line, $by)->accepted_cents;
        }, $request, $tenant, $company, $members);

        if (is_int($accepted)) {
            Inertia::flash('toast', ['type' => 'success', 'message' => 'Comprobante aceptado por '.Mxn::withCode($accepted).'.']);
        }

        return $redirect;
    }

    public function rejectLine(AccountingDecisionRequest $request, mixed $tenant, string $expenseRequest, string $line, ReviewLine $review, CurrentTenant $company, MemberLookup $members): RedirectResponse
    {
        self::lineOf($expenseRequest, $line);

        return $this->answer($expenseRequest, 'Comprobante rechazado.', fn (Decider $by) => $review->handle($line, false, $by, $request->string('reason')->toString()), $request, $tenant, $company, $members);
    }

    public function undoLine(AccountingDecisionRequest $request, mixed $tenant, string $expenseRequest, string $line, UndoReceiptReview $undo, CurrentTenant $company, MemberLookup $members): RedirectResponse
    {
        self::lineOf($expenseRequest, $line);

        return $this->answer($expenseRequest, 'Revisión deshecha: el comprobante vuelve a «Por revisar».', fn (Decider $by) => $undo->handle($line, $by, $request->string('reason')->toString()), $request, $tenant, $company, $members);
    }

    public function paid(AccountingDecisionRequest $request, mixed $tenant, string $expenseRequest, MarkPaid $pay, CurrentTenant $company, MemberLookup $members): RedirectResponse
    {
        return $this->answer($expenseRequest, 'Reembolso marcado como pagado.', fn (Decider $by) => $pay->handle($expenseRequest, $by), $request, $tenant, $company, $members);
    }

    public function undoPaid(AccountingDecisionRequest $request, mixed $tenant, string $expenseRequest, UndoPayment $undo, CurrentTenant $company, MemberLookup $members): RedirectResponse
    {
        return $this->answer($expenseRequest, 'Pago deshecho.', fn (Decider $by) => $undo->handle($expenseRequest, $by, $request->string('reason')->toString()), $request, $tenant, $company, $members);
    }

    public function undoReturned(AccountingDecisionRequest $request, mixed $tenant, string $expenseRequest, UndoReturn $undo, CurrentTenant $company, MemberLookup $members): RedirectResponse
    {
        return $this->answer($expenseRequest, 'Devolución deshecha.', fn (Decider $by) => $undo->handle($expenseRequest, $by, $request->string('reason')->toString()), $request, $tenant, $company, $members);
    }

    public function confirmReturn(AccountingDecisionRequest $request, mixed $tenant, string $expenseRequest, ConfirmReturn $confirm, CurrentTenant $company, MemberLookup $members): RedirectResponse
    {
        return $this->answer($expenseRequest, 'Devolución confirmada.', fn (Decider $by) => $confirm->handle($expenseRequest, $by), $request, $tenant, $company, $members);
    }

    public function resolveOverdue(AccountingDecisionRequest $request, mixed $tenant, string $expenseRequest, ResolveOverdue $resolve, CurrentTenant $company, MemberLookup $members): RedirectResponse
    {
        $how = $request->enum('resolution', OverdueResolution::class) ?? abort(422);

        return $this->answer($expenseRequest, 'Anticipo vencido resuelto.', fn (Decider $by) => $resolve->handle($expenseRequest, $how, $by), $request, $tenant, $company, $members);
    }

    /** A receipt of another request than the one of the address is a 404: whoever decides was cleared for that one only. */
    private static function lineOf(string $requestId, string $lineId): void
    {
        ExpenseLine::query()->where('request_id', $requestId)->findOrFail($lineId, ['id']);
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
