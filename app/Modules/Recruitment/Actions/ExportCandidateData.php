<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Actions;

use App\Actions\RecordAudit;
use App\Modules\Recruitment\Models\Candidate;
use App\Modules\Recruitment\Support\CandidateArchive;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * «Exportar sus datos» (design §6.9): the candidate's archive as a download, by whoever attends the privacy of candidates
 * or by the person from the link of the answer to their request (`$by` null: the bitácora says the candidate did). Every
 * copy goes to the bitácora with how many files it carried; the file is named by the day, never by the person.
 */
final readonly class ExportCandidateData
{
    public function __construct(private CandidateArchive $archive, private RecordAudit $audit) {}

    public function handle(Candidate $candidate, ?int $by): StreamedResponse
    {
        ['bytes' => $bytes, 'files' => $files] = $this->archive->build($candidate);
        $record = fn () => $this->audit->handle('recruitment.candidate_exported', $candidate, $by === null ? ['count' => $files, 'channel' => 'candidate'] : ['count' => $files]);
        // The candidate is no member: no person of the company is the actor of their own download.
        $by === null ? Context::scope($record, ['user_id' => null, 'impersonator_id' => null]) : $record();
        Log::info('recruitment.candidate_exported', ['candidate_id' => $candidate->id, 'files' => $files, 'by' => $by]);

        return new StreamedResponse(function () use ($bytes): void {
            echo $bytes;
        }, 200, [
            'Content-Type' => 'application/zip',
            'Content-Disposition' => 'attachment; filename="datos-de-candidato-'.CarbonImmutable::now(config()->string('app.display_timezone'))->toDateString().'.zip"',
            'Cache-Control' => 'no-store, private',
        ]);
    }
}
