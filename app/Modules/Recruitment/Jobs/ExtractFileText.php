<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Jobs;

use App\Modules\Recruitment\Models\CandidateFile;
use App\Modules\Recruitment\Support\CvText;
use App\Modules\Recruitment\Support\RecruitmentFiles;
use App\Modules\Tenancy\Contracts\Companies;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

/**
 * Reads the text of a candidate's file once it is stored, in the queue: a slow PDF never holds the person's application.
 * The text is kept encrypted, as it is; it is cleaned only right before an AI reads it. A file without text to read is
 * unreadable, and the AI does not run on it.
 */
final class ExtractFileText implements ShouldQueue, ShouldQueueAfterCommit
{
    use Queueable;

    public int $tries = 3; // @pest-mutate-ignore: DecrementInteger,IncrementInteger

    /** @var list<int> Seconds before the second and the third try. */
    public array $backoff = [60, 300]; // @pest-mutate-ignore: DecrementInteger,IncrementInteger,RemoveArrayItem

    public function __construct(public readonly string $tenantId, public readonly string $fileId) {}

    public function handle(Companies $companies, RecruitmentFiles $files, CvText $text): void
    {
        $companies->enter($this->tenantId);
        $file = CandidateFile::query()->find($this->fileId);

        if ($file === null || $file->text_status !== 'pending') {
            return;
        }

        $extracted = $text->extract($files->read($file->path), $file->mime);
        $file->update(['extracted_text' => $extracted, 'text_status' => $extracted === null ? 'unreadable' : 'ok']);

        Log::info('recruitment.file_text_extracted', ['file_id' => $file->id, 'readable' => $extracted !== null]);
    }
}
