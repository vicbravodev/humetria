<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Support;

use App\Modules\Recruitment\Contracts\HiredFiles;
use App\Modules\Recruitment\Data\HiredCvData;
use App\Modules\Recruitment\Models\CandidateFile;

final readonly class EloquentHiredFiles implements HiredFiles
{
    public function __construct(private RecruitmentFiles $files) {}

    public function cvFor(string $employeeId): ?HiredCvData
    {
        $application = HiredApplication::latestOf($employeeId);
        // The current CV is the latest: a new one never overwrites another.
        $cv = $application === null ? null : CandidateFile::query()->where('candidate_id', $application->candidate_id)->where('kind', 'cv')
            ->orderByDesc('created_at')->orderByDesc('id')->first(['id', 'path', 'mime', 'original_name']);

        return $cv === null ? null : new HiredCvData($cv->original_name, $cv->mime, $this->files->read($cv->path));
    }
}
