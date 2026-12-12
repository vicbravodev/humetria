<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Http\Controllers;

use App\Modules\Expenses\Actions\CaptureExpense;
use App\Modules\Expenses\Exceptions\AlreadySent;
use App\Modules\Expenses\Exceptions\RequestRefused;
use App\Modules\Expenses\Http\Requests\DraftRefusals;
use App\Modules\Expenses\Http\Requests\DraftRequest;
use App\Modules\Expenses\Support\DraftPages;
use App\Modules\WorkerAccess\Contracts\WorkerApp;
use Illuminate\Http\JsonResponse;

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
}
