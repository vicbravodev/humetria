<?php

declare(strict_types=1);

namespace App\Modules\Organization\Support;

use App\Modules\Organization\Models\SignupLink;
use App\Modules\Tenancy\Contracts\Companies;
use App\Modules\Tenancy\Contracts\WorkCenters;

/**
 * Finds the signup link of a token and works inside its company from then on. The token is the credential of the link:
 * one that is unknown or of a company that may not be used gives the same answer (null), which names no company.
 */
final readonly class PublicSignupLinks
{
    public function __construct(private Companies $companies, private WorkCenters $workCenters) {}

    public function open(string $token): ?OpenedSignupLink
    {
        $link = SignupLink::query()->withoutGlobalScopes()->where('token_hash', hash('sha256', $token))->first();

        if ($link === null) {
            return null;
        }

        $company = $this->companies->enter($link->tenant_id);

        if ($company->blocked) {
            return null;
        }

        $profile = $this->workCenters->findActive($link->work_center_id) === null ? null : $this->workCenters->profile($link->work_center_id);

        return new OpenedSignupLink($link, $company->tradeName, $profile?->name, $link->area?->name, $profile->legalName ?? '', $profile->address ?? '');
    }
}
