<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Support;

use App\Modules\Expenses\Jobs\ExpenseToApprove;
use App\Modules\Expenses\Models\ExpenseRequest;

/**
 * The emails of a request of the current company, by mail only. Each one is a job that waits for the request to be saved
 * for good, is tried again if the mail server fails, and reads the request when it runs: one that changed in between tells
 * nobody what is no longer true. Whoever has no email gets none. The addresses of the person's pages carry no credential.
 */
final readonly class ExpenseNotifier
{
    /** Tells the manager who has the step that it is theirs to answer. With nobody, it is with accounting: no manager is told. */
    public function toApprove(ExpenseRequest $request): void
    {
        if ($request->approver_employee_id !== null) {
            ExpenseToApprove::dispatch($request->tenant_id, $request->id, $request->approver_employee_id);
        }
    }
}
