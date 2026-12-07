<?php

declare(strict_types=1);

namespace App\Modules\WorkerAccess\Support;

use App\Modules\Tenancy\Contracts\Companies;
use App\Modules\WorkerAccess\Enums\LinkKind;
use App\Modules\WorkerAccess\Models\WorkerAccessLink;

/**
 * The invitation the app opens, whose token (or short code) travels in the body: only one RH issued that may still be spent, of a person who
 * is active, in a company that operates. It enters that company. Null for anything else, and nothing says which.
 */
final readonly class AppInvitations
{
    public function __construct(private Companies $companies, private PortalPeople $people) {}

    public function find(string $token): ?WorkerAccessLink
    {
        return $this->usable(WorkerAccessLink::findPendingInAnyCompany($token));
    }

    /** The same invitation by its short code, as WorkerAccessLink::normalizeCode() reads it. */
    public function findByCode(string $code): ?WorkerAccessLink
    {
        return $this->usable(WorkerAccessLink::findPendingByCodeInAnyCompany($code));
    }

    private function usable(?WorkerAccessLink $link): ?WorkerAccessLink
    {
        if ($link === null || $link->kind !== LinkKind::Issued || $this->companies->enter($link->tenant_id)->blocked) {
            return null;
        }

        return $this->people->find($link->employee_id)?->active === true ? $link : null;
    }
}
