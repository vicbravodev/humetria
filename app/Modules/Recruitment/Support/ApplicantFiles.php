<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Support;

use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

/**
 * Stores the files of an application before its rows are written: the CV and, when asked, the file each question asks.
 * A company without room for them makes a field error the person reads, and if one file fails the ones stored before it
 * are given back.
 */
final readonly class ApplicantFiles
{
    public function __construct(private RecruitmentFiles $files) {}

    /**
     * @return array<string, StoredFile> the CV under 'cv', each attachment under its question
     *
     * @throws ValidationException when a file is not a PDF or a Word document, weighs over 10 MB, or the company has no room.
     */
    public function store(ApplicantData $data, string $tenantId, bool $withAttachments): array
    {
        $stored = [];

        try {
            $stored['cv'] = $this->put($data, 'cv', $tenantId);

            foreach ($withAttachments ? array_keys($data->attachments) : [] as $questionId) {
                $stored[$questionId] = $this->put($data, $questionId, $tenantId);
            }
        } catch (Throwable $exception) {
            $this->discard($stored);

            throw $exception;
        }

        return $stored;
    }

    /** @param  array<string, StoredFile>  $stored */
    public function discard(array $stored): void
    {
        foreach ($stored as $file) {
            $this->files->delete($file->path);
        }
    }

    private function put(ApplicantData $data, string $key, string $tenantId): StoredFile
    {
        $cv = $key === 'cv';
        $field = $cv ? 'cv' : "answers.{$key}";

        try {
            return $this->files->put($cv ? $data->cv : $data->attachments[$key], $tenantId, $cv ? 'cv' : 'attachment', $field);
        } catch (RuntimeException) {
            Log::warning('recruitment.application_file_refused', ['reason' => 'storage']);

            throw ValidationException::withMessages([$field => $cv
                ? 'Por ahora no podemos recibir su CV. Inténtelo de nuevo más tarde.'
                : 'Por ahora no podemos recibir su archivo. Inténtelo de nuevo más tarde.']);
        }
    }
}
