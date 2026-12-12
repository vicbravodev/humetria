<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Http\Controllers;

use App\Modules\Expenses\Actions\AttachDraftReceipt;
use App\Modules\Expenses\Actions\CaptureExpense;
use App\Modules\Expenses\Actions\DeleteDraft;
use App\Modules\Expenses\Actions\MoveDraftToAdvance;
use App\Modules\Expenses\Actions\ReadInvoice;
use App\Modules\Expenses\Actions\UpdateDraft;
use App\Modules\Expenses\Exceptions\AlreadySent;
use App\Modules\Expenses\Exceptions\RequestRefused;
use App\Modules\Expenses\Http\Requests\DraftReceiptRequest;
use App\Modules\Expenses\Http\Requests\DraftRefusals;
use App\Modules\Expenses\Http\Requests\DraftRequest;
use App\Modules\Expenses\Http\Requests\DraftUpdateRequest;
use App\Modules\Expenses\Http\Requests\InvoiceReadRequest;
use App\Modules\Expenses\Http\Requests\MoveDraftRequest;
use App\Modules\Expenses\Models\ExpenseDraft;
use App\Modules\Expenses\Support\DraftPages;
use App\Modules\Expenses\Support\PortalPages;
use App\Modules\Expenses\Support\ReceiptFiles;
use App\Modules\WorkerAccess\Contracts\WorkerApp;
use App\Support\Mxn;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * What the person keeps to ask for later from the app («Por enviar», contract docs/api/gastos.md §3): only theirs; one of
 * anybody else's, of any company, does not exist. Keeping one, changing it and putting its receipt take only the session:
 * the phone asked for the face or the finger before, and an expense that waited without signal («Por subir») may come
 * hours after it.
 */
final readonly class AppDraftsController
{
    public function __construct(private WorkerApp $app) {}

    /**
     * Keeps an expense under the id the phone gave it: once (201), and the same again on a retry (200). One already sent, or
     * moved to an advance, says so with the request that has it (409), and keeps nothing.
     */
    public function store(DraftRequest $form, CaptureExpense $capture): JsonResponse
    {
        try {
            $draft = $capture->handle($form->string('id')->toString(), AppExpensesController::employeeIdOf($this->app), $form->line(), $form->fromQueue());
        } catch (AlreadySent $sent) {
            return AppExpensesController::json(['code' => 'already_sent', 'requestId' => $sent->requestId], 409);
        } catch (RequestRefused $refused) {
            return DraftRefusals::app($refused);
        }

        return AppExpensesController::json(['pending' => DraftPages::of($draft)], $draft->wasRecentlyCreated ? 201 : 200);
    }

    /**
     * Reads an invoice before it is kept: who issued it, when, for how much and the category it falls in. Keeps nothing; one
     * to another company, or that the company already holds, is refused, so what it reads is always to the company.
     */
    public function read(InvoiceReadRequest $form, ReadInvoice $read): JsonResponse
    {
        try {
            $invoice = $read->handle($form->invoice(), AppExpensesController::employeeIdOf($this->app));
        } catch (RequestRefused $refused) {
            return DraftRefusals::app($refused);
        }

        return AppExpensesController::json([
            'issuer' => $invoice->issuerName ?? $invoice->issuerRfc,
            'issuedOn' => $invoice->issuedOn->toDateString(),
            'total' => Mxn::plain($invoice->totalCents),
            'categoryId' => $invoice->categoryId,
            'forCompany' => true,
        ]);
    }

    /** Changes what the person says of an expense they keep: only what is sent. */
    public function update(DraftUpdateRequest $form, UpdateDraft $update, string $tenant, string $draft): JsonResponse
    {
        try {
            $changed = $update->handle($draft, AppExpensesController::employeeIdOf($this->app), $form->changes());
        } catch (RequestRefused $refused) {
            return DraftRefusals::app($refused);
        }

        return AppExpensesController::json(['pending' => DraftPages::of($changed)]);
    }

    /** Puts the receipt an expense waited for, or another instead of the one it had. */
    public function receipt(DraftReceiptRequest $form, AttachDraftReceipt $attach, string $tenant, string $draft): JsonResponse
    {
        $receipt = $form->receipt();

        try {
            $attached = $attach->handle($draft, AppExpensesController::employeeIdOf($this->app), $receipt['xml'], $receipt['pdf'], $receipt['photo']);
        } catch (RequestRefused $refused) {
            return DraftRefusals::app($refused);
        }

        return AppExpensesController::json(['pending' => DraftPages::of($attached)]);
    }

    /**
     * Moves an expense the person keeps to their advance whose money was given (with a recent proof, RequireAppProof): a
     * line of what was spent, under its id, as the request shows it.
     */
    public function move(MoveDraftRequest $form, MoveDraftToAdvance $move, string $tenant, string $draft): JsonResponse
    {
        try {
            $line = $move->handle($draft, AppExpensesController::employeeIdOf($this->app), $form->advanceId(), $form->paidWith(), $form->overrunReason());
        } catch (RequestRefused $refused) {
            return DraftRefusals::appMove($refused);
        }

        $lines = PortalPages::linesOf([$line->request_id], true)[$line->request_id] ?? [];

        return AppExpensesController::json(['line' => collect($lines)->firstWhere('id', $line->id)], 201);
    }

    /** Drops an expense the person keeps, with its receipt: it cannot be undone. */
    public function destroy(DeleteDraft $delete, string $tenant, string $draft): JsonResponse|Response
    {
        try {
            $delete->handle($draft, AppExpensesController::employeeIdOf($this->app));
        } catch (RequestRefused $refused) {
            return DraftRefusals::app($refused);
        }

        return response()->noContent()->header('Cache-Control', 'no-store, private');
    }

    /**
     * The photo or the PDF of an expense the person keeps (`?kind=photo|pdf`). Never its XML: the app shows who issued the
     * invoice and its total. A kind it does not have, or an expense of anybody else, is a 404 that says nothing more.
     */
    public function file(Request $http, ReceiptFiles $files, string $tenant, string $draft): StreamedResponse
    {
        $found = ExpenseDraft::query()->where('employee_id', AppExpensesController::employeeIdOf($this->app))->findOrFail($draft);
        $path = match ($http->query('kind')) {
            'pdf' => $found->pdf_path,
            'photo' => $found->photo_path,
            default => null,
        };

        return $files->stream($path ?? abort(404), 'comprobante-'.substr($found->id, 0, 8));
    }
}
