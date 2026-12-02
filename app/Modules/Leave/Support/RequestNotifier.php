<?php

declare(strict_types=1);

namespace App\Modules\Leave\Support;

use App\Modules\Leave\Jobs\RequestCancelled;
use App\Modules\Leave\Jobs\RequestDecided;
use App\Modules\Leave\Jobs\RequestEscalated;
use App\Modules\Leave\Jobs\RequestToDecide;
use App\Modules\Leave\Jobs\RequestWithdrawn;
use App\Modules\Leave\Models\LeaveRequest;

/**
 * The emails of a request of the current company, by mail only. Each one is a job that waits for the request to be saved
 * for good, is tried again if the mail server fails, and reads the request when it runs: one that changed in between tells
 * nobody what is no longer true. Whoever has no email gets none. The addresses of the person's pages carry no credential:
 * they enter first.
 */
final readonly class RequestNotifier
{
    /**
     * Tells whoever it is to answer a request that waits: its manager or, with none, the owner.
     */
    public function waiting(LeaveRequest $request): void
    {
        $request->approver_employee_id === null ? $this->escalated($request) : $this->toDecide($request);
    }

    /**
     * Tells the manager whose it is to answer, with the address of their team's requests in their pages.
     */
    public function toDecide(LeaveRequest $request): void
    {
        if ($request->approver_employee_id !== null) {
            RequestToDecide::dispatch($request->tenant_id, $request->id, $request->approver_employee_id);
        }
    }

    /**
     * Tells the owner a request reached RH: the same recipient as the digests of the other tools.
     */
    public function escalated(LeaveRequest $request): void
    {
        RequestEscalated::dispatch($request->tenant_id, $request->id);
    }

    /**
     * Tells who asked what was answered, with the address of their vacations in their pages.
     */
    public function decided(LeaveRequest $request): void
    {
        RequestDecided::dispatch($request->tenant_id, $request->id);
    }

    /**
     * Tells the manager who approved it that the person cancelled it, or the person that RH cancelled it. What the person
     * cancelled while it still waited, or that RH had approved (no manager ever saw it), tells no manager; what the system
     * cancels because the person left tells nobody.
     */
    public function cancelled(LeaveRequest $request, Decider $by): void
    {
        if ($by->userId !== null) {
            RequestWithdrawn::dispatch($request->tenant_id, $request->id);
        } elseif (! $by->isHr && $request->decided_by_employee_id !== null) {
            RequestCancelled::dispatch($request->tenant_id, $request->id);
        }
    }

    /**
     * Tells the person their request was cancelled because all its days went by and nobody answered it.
     */
    public function lapsed(LeaveRequest $request): void
    {
        RequestWithdrawn::dispatch($request->tenant_id, $request->id, true);
    }
}
