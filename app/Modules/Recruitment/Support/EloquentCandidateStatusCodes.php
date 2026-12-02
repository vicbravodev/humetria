<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Support;

use App\Modules\Recruitment\Contracts\CandidateStatusCodes;
use App\Modules\Recruitment\Models\CareersStatusCode;
use App\Modules\Tenancy\Contracts\Companies;

final readonly class EloquentCandidateStatusCodes implements CandidateStatusCodes
{
    public function __construct(private Companies $companies) {}

    public function address(string $code): ?string
    {
        $statusCode = CareersStatusCode::findInAnyCompany($code);

        return $statusCode === null ? null : route('careers.status.show', $this->companies->enter($statusCode->tenant_id)->slug);
    }
}
