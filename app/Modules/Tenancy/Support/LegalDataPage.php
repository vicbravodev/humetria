<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Support;

use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * What «Datos legales» sends to the browser: the company's legal name, RFC and trade name, its employer registration, and
 * the registration each center in use goes out with in its report (its own or the company's), 25 at a time by name.
 */
final readonly class LegalDataPage
{
    public const int PER_PAGE = 25;

    /**
     * @return array{legal: array{legalName: string, rfc: string, tradeName: string}, employerRegistration: string|null, centers: LengthAwarePaginator<int, array{id: string, name: string, registration: string|null, fromCompany: bool}>}
     */
    public function props(Tenant $tenant): array
    {
        $company = $tenant->employer_registration;
        $centers = WorkCenter::query()
            ->whereNull('archived_at')
            ->orderBy('name')
            ->orderBy('id')
            ->paginate(self::PER_PAGE, ['id', 'name', 'employer_registration'])
            ->withQueryString()
            ->through(fn (WorkCenter $center): array => [
                'id' => $center->id,
                'name' => $center->name,
                'registration' => $center->employer_registration ?? $company,
                'fromCompany' => $center->employer_registration === null && $company !== null,
            ]);

        return [
            'legal' => ['legalName' => $tenant->legal_name, 'rfc' => $tenant->rfc, 'tradeName' => $tenant->trade_name],
            'employerRegistration' => $company,
            'centers' => $centers,
        ];
    }
}
