<?php

declare(strict_types=1);

namespace App\Modules\Onboarding\Actions;

use App\Modules\Onboarding\Enums\DocumentStatus;
use App\Modules\Onboarding\Enums\FileStatus;
use App\Modules\Onboarding\Jobs\SendOnboardingDocuments;
use App\Modules\Onboarding\Models\DocumentRequirement;
use App\Modules\Onboarding\Models\OnboardingDocument;
use App\Modules\Onboarding\Models\OnboardingFile;
use App\Modules\Onboarding\Support\OnboardingFiles;
use App\Modules\Onboarding\Support\RequirementCatalog;
use App\Modules\Organization\Contracts\Newcomers;
use App\Modules\Recruitment\Contracts\HiredFiles;
use App\Modules\Tenancy\Contracts\CurrentTenant;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Opens the onboarding file of an active person of the current company: one document to hand in for each requirement of the
 * catalog that is still active, and, when they were hired through Reclutamiento, the CV of the application, already
 * accepted. A person with a file in progress keeps it: a second opening (a retried job, two clicks) finds the same one.
 * Opened on its own when someone joins a work center (OpenOnHire), by hand for whoever has none (a union's roster). A new
 * file asks the person for its documents 5 minutes later (criterio C-17): on a hire, the invitation to the portal goes first.
 */
final readonly class OpenOnboardingFile
{
    public const string CV = 'CV de la postulación';

    public function __construct(private CurrentTenant $tenant, private Newcomers $people, private RequirementCatalog $catalog, private HiredFiles $hired, private OnboardingFiles $files) {}

    /** The file in progress of the person, or null when they are not an active person of the company. */
    public function handle(string $employeeId, ?int $by = null): ?OnboardingFile
    {
        $person = $this->people->find($employeeId);

        if ($person === null || ! $person->active) {
            return null;
        }

        $open = self::inProgress($employeeId);

        if ($open !== null) {
            return $open;
        }

        $tenantId = $this->tenant->id();
        $this->catalog->ensure($tenantId);
        $cv = $this->keepCv($tenantId, $employeeId);

        try {
            $file = DB::transaction(fn (): OnboardingFile => $this->open($tenantId, $employeeId, $by, $cv));
        } catch (UniqueConstraintViolationException) {
            // Another opening of the same person won the race: theirs is the file, and the CV kept here is not needed.
            $cv === null ? null : $this->files->delete($cv['path']);

            return self::inProgress($employeeId);
        }

        SendOnboardingDocuments::dispatch($tenantId, $file->id)->delay(now()->addMinutes(5));
        Log::info('onboarding.file_opened', ['file_id' => $file->id, 'employee_id' => $employeeId, 'documents' => OnboardingDocument::query()->where('onboarding_file_id', $file->id)->count(), 'by' => $by]);

        return $file;
    }

    private static function inProgress(string $employeeId): ?OnboardingFile
    {
        return OnboardingFile::inProgress()->where('employee_id', $employeeId)->first();
    }

    /** @param  array{path: string, mime: string, bytes: int, name: string}|null  $cv */
    private function open(string $tenantId, string $employeeId, ?int $by, ?array $cv): OnboardingFile
    {
        $file = OnboardingFile::query()->create(['tenant_id' => $tenantId, 'employee_id' => $employeeId, 'status' => FileStatus::Collecting, 'opened_by_user_id' => $by]);
        $requirements = DocumentRequirement::query()->whereNull('archived_at')->orderBy('position')->orderBy('name')->get(['id', 'name', 'required']);

        foreach ($requirements as $position => $requirement) {
            OnboardingDocument::query()->create(['tenant_id' => $tenantId, 'onboarding_file_id' => $file->id, 'document_requirement_id' => $requirement->id,
                'name' => $requirement->name, 'required' => $requirement->required, 'position' => $position, 'status' => DocumentStatus::Pending]);
        }

        if ($cv !== null) {
            $now = now();
            OnboardingDocument::query()->create(['tenant_id' => $tenantId, 'onboarding_file_id' => $file->id, 'name' => self::CV, 'required' => false, 'position' => count($requirements),
                'status' => DocumentStatus::Accepted, 'path' => $cv['path'], 'mime' => $cv['mime'], 'bytes' => $cv['bytes'], 'original_name' => $cv['name'], 'uploaded_at' => $now, 'reviewed_at' => $now]);
        }

        return $file;
    }

    /**
     * The CV of the person's hire, copied to the onboarding disk; null without one. A plan with no room left keeps the
     * file from getting it, never the file from opening: a retry would not make room.
     *
     * @return array{path: string, mime: string, bytes: int, name: string}|null
     */
    private function keepCv(string $tenantId, string $employeeId): ?array
    {
        $cv = $this->hired->cvFor($employeeId);

        if ($cv === null) {
            return null;
        }

        try {
            return ['path' => $this->files->keep($tenantId, $cv->contents, $cv->mime), 'mime' => $cv->mime, 'bytes' => strlen($cv->contents), 'name' => $cv->filename];
        } catch (RuntimeException) {
            Log::warning('onboarding.cv_not_kept', ['employee_id' => $employeeId]);

            return null;
        }
    }
}
