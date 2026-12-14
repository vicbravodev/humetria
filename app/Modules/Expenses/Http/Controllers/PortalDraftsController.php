<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Http\Controllers;

use App\Modules\Expenses\Actions\AttachDraftReceipt;
use App\Modules\Expenses\Actions\CaptureExpense;
use App\Modules\Expenses\Actions\DeleteDraft;
use App\Modules\Expenses\Actions\MoveDraftToAdvance;
use App\Modules\Expenses\Actions\SendReimbursement;
use App\Modules\Expenses\Actions\UpdateDraft;
use App\Modules\Expenses\Exceptions\AlreadySent;
use App\Modules\Expenses\Exceptions\DraftsRefused;
use App\Modules\Expenses\Exceptions\RequestRefused;
use App\Modules\Expenses\Http\Requests\DraftReceiptRequest;
use App\Modules\Expenses\Http\Requests\DraftRefusals;
use App\Modules\Expenses\Http\Requests\DraftRequest;
use App\Modules\Expenses\Http\Requests\DraftUpdateRequest;
use App\Modules\Expenses\Http\Requests\MoveDraftRequest;
use App\Modules\Expenses\Http\Requests\SendReimbursementRequest;
use App\Modules\Expenses\Support\DraftPages;
use App\Modules\Expenses\Support\PortalVisitor;
use App\Modules\Expenses\Support\ReceiptFiles;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * What the person keeps to ask for later, from their portal («Por enviar», plan §7): the same as in the app (AppDraftsController,
 * AppExpensesController), each change after a recent proof (`worker.proof`). Only theirs: one of anybody else's is a 404.
 * Done, it says so and goes back to «Mis gastos», or to the request it went to; what cannot be done goes back to the page,
 * as "usted", on its field.
 */
final readonly class PortalDraftsController
{
    public function __construct(private PortalVisitor $visitor) {}

    /** Keeps an expense, once under its id; one already sent goes to the request that has it. */
    public function store(string $tenant, DraftRequest $form, CaptureExpense $capture): RedirectResponse
    {
        try {
            $capture->handle($form->draftId(), $this->person(), $form->line());
        } catch (AlreadySent $sent) {
            return self::said('Ese gasto ya está en su solicitud.', 'portal.expenses.requests.show', [$tenant, $sent->requestId]);
        } catch (RequestRefused $refused) {
            throw DraftRefusals::portal($refused);
        }

        return self::said('Guardamos su gasto en «Por enviar».', 'portal.expenses.show', [$tenant]);
    }

    public function update(string $tenant, string $pending, DraftUpdateRequest $form, UpdateDraft $update): RedirectResponse
    {
        try {
            $update->handle($pending, $this->person(), $form->changes());
        } catch (RequestRefused $refused) {
            throw DraftRefusals::portal($refused);
        }

        return self::said('Guardamos los cambios del gasto.', 'portal.expenses.show', [$tenant]);
    }

    public function receipt(string $tenant, string $pending, DraftReceiptRequest $form, AttachDraftReceipt $attach): RedirectResponse
    {
        $receipt = $form->receipt();

        try {
            $attach->handle($pending, $this->person(), $receipt['xml'], $receipt['pdf'], $receipt['photo']);
        } catch (RequestRefused $refused) {
            throw DraftRefusals::portal($refused);
        }

        return self::said('Agregamos el comprobante.', 'portal.expenses.show', [$tenant]);
    }

    /** Moves it to the person's advance whose money was given, and goes to it. */
    public function move(string $tenant, string $pending, MoveDraftRequest $form, MoveDraftToAdvance $move): RedirectResponse
    {
        try {
            $line = $move->handle($pending, $this->person(), $form->advanceId(), $form->paidWith(), $form->overrunReason());
        } catch (RequestRefused $refused) {
            throw DraftRefusals::portalMove($refused);
        }

        return self::said('Pasamos el gasto a su anticipo.', 'portal.expenses.requests.show', [$tenant, $line->request_id]);
    }

    public function remove(string $tenant, string $pending, DeleteDraft $delete): RedirectResponse
    {
        try {
            $delete->handle($pending, $this->person());
        } catch (RequestRefused $refused) {
            throw DraftRefusals::portal($refused);
        }

        return self::said('Borramos el gasto.', 'portal.expenses.show', [$tenant]);
    }

    /** The photo or the PDF of an expense the person keeps (`?kind=photo|pdf`), opened from its row. */
    public function file(Request $http, string $tenant, string $pending, ReceiptFiles $files): StreamedResponse
    {
        return DraftPages::file($files, $this->person(), $pending, $http->query('kind'));
    }

    /** Asks to be reimbursed for expenses the person keeps, and goes to the request. */
    public function send(string $tenant, SendReimbursementRequest $form, SendReimbursement $send): RedirectResponse
    {
        try {
            $request = $send->handle($form->sending($this->person()));
        } catch (DraftsRefused $refused) {
            throw DraftRefusals::portalDrafts($refused);
        } catch (RequestRefused $refused) {
            throw DraftRefusals::portal($refused);
        }

        return self::said('Enviamos su solicitud de reembolso.', 'portal.expenses.requests.show', [$tenant, $request->id]);
    }

    private function person(): string
    {
        return $this->visitor->current()->employeeId;
    }

    /** @param  list<string>  $parameters */
    private static function said(string $message, string $route, array $parameters): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return to_route($route, $parameters);
    }
}
