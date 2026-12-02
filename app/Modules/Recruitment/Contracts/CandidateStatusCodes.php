<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Contracts;

/**
 * The short codes of the candidates' status pages (H21): WorkerAccess serves `/m/{code}` (the address of every WhatsApp button
 * Meta approved) and asks here for a code that is not of the portal.
 */
interface CandidateStatusCodes
{
    /** The address of the status page of the code's company, or null when no company has that code. */
    public function address(string $code): ?string;
}
