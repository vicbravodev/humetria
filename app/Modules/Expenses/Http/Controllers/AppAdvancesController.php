<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Http\Controllers;

use App\Modules\Expenses\Actions\SubmitRequest;
use App\Modules\Expenses\Exceptions\RequestRefused;
use App\Modules\Expenses\Http\Requests\AppAdvanceRequest;
use App\Modules\Expenses\Http\Requests\DraftRefusals;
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
}
