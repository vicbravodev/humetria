<?php

declare(strict_types=1);

namespace App\Modules\Signatures\Contracts;

use App\Modules\Signatures\Data\SignatureSummary;

/** The actas of the current company, as other modules show them next to what was signed. */
interface SignatureRecords
{
    /**
     * The summary of each acta given, by id; ids of no acta of the company are left out.
     *
     * @param  list<string>  $ids
     * @return array<string, SignatureSummary>
     */
    public function summaries(array $ids): array;
}
