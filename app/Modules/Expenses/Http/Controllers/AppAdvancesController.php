<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Http\Controllers;

use App\Modules\Expenses\Actions\AddProofLine;
use App\Modules\Expenses\Actions\DeclareNothingSpent;
use App\Modules\Expenses\Actions\SubmitProof;
use App\Modules\Expenses\Actions\SubmitRequest;
use App\Modules\Expenses\Exceptions\DraftsRefused;
use App\Modules\Expenses\Exceptions\RequestRefused;
use App\Modules\Expenses\Http\Requests\AppAdvanceRequest;
use App\Modules\Expenses\Http\Requests\AppProofLineRequest;
use App\Modules\Expenses\Http\Requests\DraftRefusals;
use App\Modules\Expenses\Http\Requests\SubmitProofRequest;
use App\Modules\Expenses\Models\ExpenseLine;
use App\Modules\WorkerAccess\Contracts\WorkerApp;
use Illuminate\Http\JsonResponse;

/**
 * Advances in the app (plan §8, contract docs/api/gastos.md), with the rules of the portal's (PortalExpensesController,
 * PortalProofController): the app's session says who the person is, and only ever acts on what is theirs.
 */
final readonly class AppAdvancesController
{
    public function __construct(private WorkerApp $app) {}

    /** Asks for an advance with the portal's fields (P12), with a recent proof (RequireAppProof). */
    public function store(AppAdvanceRequest $form, SubmitRequest $submit): JsonResponse
    {
        try {
            $advance = $submit->handle($form->draft(AppExpensesController::employeeIdOf($this->app)));
        } catch (RequestRefused $refused) {
            return DraftRefusals::appAdvance($refused);
        }

        return AppExpensesController::json(['id' => $advance->id], 201);
    }

    /**
     * Adds what was spent to the person's advance whose money was given, with its receipt or none yet, with the session
     * alone: the phone asked for the face as it was kept, and one that waited without signal may come hours after (§6b).
     * Under an id already added to this advance, that line comes back as it is (200).
     */
    public function storeLine(AppProofLineRequest $form, AddProofLine $add, string $tenant, string $request): JsonResponse
    {
        $id = $form->lineId();
        $known = $id !== null && ExpenseLine::query()->where('request_id', $request)->whereKey($id)->exists();

        try {
            $line = $add->handle($request, AppExpensesController::employeeIdOf($this->app), $form->line(), $id);
        } catch (RequestRefused $refused) {
            return DraftRefusals::appLine($refused);
        }

        return AppExpensesController::json(['line' => AppExpensesController::lineOf($line)], $known ? 200 : 201);
    }

    /**
     * Sends the proof of the person's advance, with a recent proof, with why each line goes past the policy by its id (P14):
     * every line still without its receipt, or past the policy without why, is refused by its id, all at once.
     */
    public function submitProof(SubmitProofRequest $form, SubmitProof $submit, string $tenant, string $request): JsonResponse
    {
        try {
            $sent = $submit->handle($request, AppExpensesController::employeeIdOf($this->app), $form->overrunReasons());
        } catch (DraftsRefused $refused) {
            return DraftRefusals::appProof($refused);
        } catch (RequestRefused $refused) {
            return DraftRefusals::appLine($refused);
        }

        return AppExpensesController::json(['id' => $sent->id]);
    }

    /** «No gasté nada», with a recent proof: the whole advance is to be returned. Only before anything was added to it. */
    public function nothingSpent(DeclareNothingSpent $declare, string $tenant, string $request): JsonResponse
    {
        try {
            $declared = $declare->handle($request, AppExpensesController::employeeIdOf($this->app));
        } catch (RequestRefused $refused) {
            return DraftRefusals::appLine($refused);
        }

        return AppExpensesController::json(['id' => $declared->id]);
    }
}
