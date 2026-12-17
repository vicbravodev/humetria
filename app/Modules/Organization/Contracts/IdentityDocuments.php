<?php

declare(strict_types=1);

namespace App\Modules\Organization\Contracts;

use App\Modules\Organization\Data\IdentityDocumentsData;
use App\Modules\Organization\Data\IdentityOutcome;

/**
 * A person's CURP, RFC and NSS, as other modules record and read them: encrypted, and each one of a single person of the
 * company.
 */
interface IdentityDocuments
{
    /**
     * Records the documents given (a null one stays as it was), uppercased, or the NSS without its spaces, dots and dashes. All or nothing: the
     * first one that is not well formed is `invalid`, one another person of the company has is `duplicate`, and a person
     * outside the company is `invalid` with no field. A CURP also fills the person's gender when they have none.
     */
    public function record(string $employeeId, IdentityDocumentsData $data): IdentityOutcome;

    /** The person's documents; null outside the company. */
    public function for(string $employeeId): ?IdentityDocumentsData;

    /**
     * The CURP of each of these people of the company, by their id and in the order given, in one query: who has none, is
     * of another company or is no id at all is left out.
     *
     * @param  list<string>  $employeeIds
     * @return array<string, string>
     */
    public function curps(array $employeeIds): array;

    /**
     * Who of these people of the company has no CURP recorded, in the order given, in one query and without decrypting
     * any: who is of another company or is no id at all is left out.
     *
     * @param  list<string>  $employeeIds
     * @return list<string>
     */
    public function withoutCurp(array $employeeIds): array;

    /**
     * The CURP a document's text carries, uppercased and with its check digit right: RENAPO's constancia, read from its PDF.
     * Null when it carries none, or two different ones (a birth certificate also has the parents'): nothing is guessed.
     */
    public function curpIn(string $text): ?string;
}
