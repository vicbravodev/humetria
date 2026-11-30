<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Support;

use App\Http\Impersonation;
use App\Modules\Sso\Contracts\SsoSession;

/**
 * The only companies a session may open, when it may not open every company of the person: an impersonation stays in the
 * company it started from, and a session that a company's single sign-on opened stays in the companies whose providers
 * vouched for the person (a provider speaks for its own company, never for the rest of the account). Any other one answers
 * the same 404 as a company that does not exist, and is not listed.
 */
final readonly class ReachableCompanies
{
    public function __construct(private Impersonation $impersonation, private SsoSession $sso) {}

    /** @return list<string>|null null when every company of the person is open */
    public function only(int $userId): ?array
    {
        $impersonated = $this->impersonation->tenantId();

        return $impersonated !== null ? [$impersonated] : $this->sso->confinedTo($userId);
    }
}
