<?php

declare(strict_types=1);

namespace App\Modules\Signatures\Contracts;

use App\Modules\Signatures\Data\SignatureCounts;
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

    /**
     * The company's actas signed, by module and level, and the signatures each module waits for (each source's
     * `pendingCount()`, which already says nothing of a module the company does not have).
     */
    public function counts(): SignatureCounts;
}
