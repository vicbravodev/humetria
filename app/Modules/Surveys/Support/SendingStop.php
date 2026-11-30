<?php

declare(strict_types=1);

namespace App\Modules\Surveys\Support;

use App\Modules\Tenancy\Contracts\Companies;
use App\Modules\Tenancy\Contracts\CompanyModules;

/**
 * Why the current company may not open applications nor send links now: blocked, or without the module. Asked to the modules
 * themselves: a company with no plan reads as unrestricted in its summary, yet this module is only had by grant.
 */
final readonly class SendingStop
{
    private const string MODULE = 'custom_surveys';

    public function __construct(private Companies $companies, private CompanyModules $modules) {}

    /** 'blocked', 'module', or null when it may go on. */
    public function reason(): ?string
    {
        $company = $this->companies->current();

        return match (true) { // @pest-mutate-ignore: TrueToFalse
            $company->blocked => 'blocked',
            ! $this->modules->enabled($company->id, self::MODULE) => 'module',
            default => null,
        };
    }
}
