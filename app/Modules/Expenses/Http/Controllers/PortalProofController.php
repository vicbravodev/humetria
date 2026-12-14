<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Expenses\Actions\AddProofLine;
use App\Modules\Expenses\Actions\AttachReceipt;
use App\Modules\Expenses\Actions\CancelRequest;
use App\Modules\Expenses\Actions\DeclareNothingSpent;
use App\Modules\Expenses\Actions\RemoveLine;
use App\Modules\Expenses\Actions\SubmitProof;
use App\Modules\Expenses\Data\Decider;
use App\Modules\Expenses\Enums\RequestStatus;
use App\Modules\Expenses\Exceptions\DraftsRefused;
use App\Modules\Expenses\Exceptions\RequestRefused;
use App\Modules\Expenses\Http\Requests\DraftRefusals;
use App\Modules\Expenses\Http\Requests\PortalExpenseRequest;
use App\Modules\Expenses\Http\Requests\PortalProofLineRequest;
use App\Modules\Expenses\Http\Requests\PortalReceiptRequest;
use App\Modules\Expenses\Http\Requests\SubmitProofRequest;
use App\Modules\Expenses\Models\ExpenseLine;
use App\Modules\Expenses\Models\ExpenseRequest;
use App\Modules\Expenses\Support\PortalVisitor;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

/**
 * What a person does with a request of theirs once it was answered, from their portal: proving the advance whose money was
 * given (adding what was spent and sending it, or saying they spent nothing of it), replacing or taking out a receipt accounting rejected, and cancelling it.
 * The session says who they are: a request of someone else, or a line of another request, is a 404.
 */
final class PortalProofController extends Controller
{
    public function storeLine(string $tenant, string $request, PortalProofLineRequest $form, PortalVisitor $visitor, AddProofLine $add): RedirectResponse
    {
        $person = $visitor->current()->employeeId;

        return $this->done($tenant, $request, 'Agregamos el gasto. Envíe la comprobación cuando tenga todos.', fn () => $add->handle($request, $person, $form->line()));
    }

    public function replaceReceipt(string $tenant, string $request, string $line, PortalReceiptRequest $form, PortalVisitor $visitor, AttachReceipt $attach): RedirectResponse
    {
        $person = $visitor->current()->employeeId;
        self::lineOf($request, $line);
        $receipt = $form->receipt();

        return $this->done($tenant, $request, 'Reemplazamos el comprobante. Contabilidad lo revisará de nuevo.', function () use ($attach, $line, $person, $receipt, $form): ExpenseLine {
            try {
                return $attach->replace($line, $person, $receipt['xml'], $receipt['pdf'], $receipt['photo'], $form->overrunReason());
            } catch (RequestRefused $refused) {
                // Why it goes past is said on the field of this form, not on a line of a new request.
                throw $refused->reason === 'overrun_reason_missing' ? DraftRefusals::portal($refused) : $refused;
            }
        });
    }

    public function removeLine(string $tenant, string $request, string $line, PortalVisitor $visitor, RemoveLine $remove): RedirectResponse
    {
        $person = $visitor->current()->employeeId;
        self::lineOf($request, $line);

        return $this->done($tenant, $request, 'Quitamos el gasto.', fn () => $remove->handle($line, $person));
    }

    /** Every line still without its receipt, or past the policy without why, is said on its own line, all at once. */
    public function submitProof(string $tenant, string $request, SubmitProofRequest $form, PortalVisitor $visitor, SubmitProof $submit): RedirectResponse
    {
        $person = $visitor->current()->employeeId;

        try {
            return $this->done($tenant, $request, 'Enviamos su comprobación. Contabilidad revisará cada comprobante.', fn () => $submit->handle($request, $person, $form->overrunReasons()));
        } catch (DraftsRefused $refused) {
            throw DraftRefusals::portalProof($refused);
        }
    }

    /** «No gasté nada»: the whole advance is to be returned. */
    public function nothingSpent(string $tenant, string $request, PortalVisitor $visitor, DeclareNothingSpent $declare): RedirectResponse
    {
        $person = $visitor->current()->employeeId;

        return $this->done($tenant, $request, 'Registramos que no gastó su anticipo. Contabilidad confirmará cuando lo devuelva.', fn () => $declare->handle($request, $person));
    }

    public function cancel(string $tenant, string $request, PortalVisitor $visitor, CancelRequest $cancel): RedirectResponse
    {
        $person = $visitor->current()->employeeId;

        return $this->done($tenant, $request, fn (ExpenseRequest $left): string => $left->status === RequestStatus::Approved
            ? 'Su anticipo queda por devolver. Contabilidad confirmará cuando lo devuelva.'
            : 'Cancelamos su solicitud.', fn () => $cancel->handle($request, Decider::requester($person)));
    }

    /** A line of another request than the one of the address is a 404, whoever's it is. */
    private static function lineOf(string $requestId, string $lineId): void
    {
        ExpenseLine::query()->where('request_id', $requestId)->findOrFail($lineId, ['id']);
    }

    /**
     * Does it, and says so (what it says may hang on what it left); what cannot be done is said, as "usted", on its field (a
     * line's, as the first one).
     *
     * @template T
     *
     * @param  string|callable(T): string  $message
     * @param  callable(): T  $act
     */
    private function done(string $tenant, string $request, string|callable $message, callable $act): RedirectResponse
    {
        try {
            $left = $act();
        } catch (RequestRefused $refused) {
            throw PortalExpenseRequest::refusal(new RequestRefused($refused->reason, $refused->lineIndex ?? 0, $refused->getPrevious()));
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => is_string($message) ? $message : $message($left)]);

        return to_route('portal.expenses.requests.show', [$tenant, $request]);
    }
}
