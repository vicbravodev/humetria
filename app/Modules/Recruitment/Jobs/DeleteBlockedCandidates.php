<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Jobs;

use App\Actions\RecordAudit;
use App\Modules\Recruitment\Models\Application;
use App\Modules\Recruitment\Models\Candidate;
use App\Modules\Recruitment\Models\CandidateFile;
use App\Modules\Recruitment\Models\RecruitmentSetting;
use App\Modules\Recruitment\Support\RecruitmentFiles;
use App\Modules\Recruitment\Support\Retention;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Each day, erases the candidates the block kept `block_days` (Support\Retention): their applications with what hangs off
 * them (interviews, scorecards, AI assessments, offers), then the person with their files, consents, ARCO requests and
 * links. The history of the stages keeps its frozen copy, without the application (metrics never change). The files leave
 * the disk once the rows are gone, giving back their quota. The bitácora keeps how many, never who.
 */
final class DeleteBlockedCandidates implements ShouldQueue
{
    use Queueable;

    public function handle(Retention $retention, RecruitmentFiles $files, RecordAudit $audit): void
    {
        $deleted = $retention->inEachCompany(function (RecruitmentSetting $setting) use ($retention, $files, $audit): int {
            $erased = 0;

            foreach ($retention->erasable($setting)->pluck('id') as $id) {
                $erased += $this->erase($retention, $setting, $files, is_string($id) ? $id : '');
            }

            if ($erased > 0) {
                $audit->handle('recruitment.candidates_deleted', null, ['count' => $erased]);
            }

            return $erased;
        });

        Log::info('recruitment.candidates_deleted', ['deleted' => $deleted]);
    }

    /** One person, under their row: one who came back meanwhile (unblocked, a new application) is left alone. */
    private function erase(Retention $retention, RecruitmentSetting $setting, RecruitmentFiles $files, string $id): int
    {
        $paths = DB::transaction(function () use ($retention, $setting, $id): ?array {
            if ($retention->erasable($setting)->whereKey($id)->lockForUpdate()->first() === null) {
                return null;
            }

            $paths = CandidateFile::query()->where('candidate_id', $id)->pluck('path')->all();
            Application::query()->where('candidate_id', $id)->delete();
            Candidate::query()->whereKey($id)->delete();

            return $paths;
        });

        foreach ($paths ?? [] as $path) {
            $files->delete(is_string($path) ? $path : '');
        }

        return $paths === null ? 0 : 1;
    }
}
