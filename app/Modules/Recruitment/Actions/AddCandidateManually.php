<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Actions;

use App\Modules\Organization\Contracts\Roster;
use App\Modules\Recruitment\Data\ManualApplicantData;
use App\Modules\Recruitment\Enums\Disposition;
use App\Modules\Recruitment\Enums\StageType;
use App\Modules\Recruitment\Enums\SystemSource;
use App\Modules\Recruitment\Enums\TransitionEvent;
use App\Modules\Recruitment\Enums\VacancyStatus;
use App\Modules\Recruitment\Jobs\ExtractFileText;
use App\Modules\Recruitment\Jobs\SendPrivacyNotice;
use App\Modules\Recruitment\Models\Application;
use App\Modules\Recruitment\Models\Candidate;
use App\Modules\Recruitment\Models\CandidateFile;
use App\Modules\Recruitment\Models\DataRequest;
use App\Modules\Recruitment\Models\PipelineStage;
use App\Modules\Recruitment\Models\Source;
use App\Modules\Recruitment\Models\StageTransition;
use App\Modules\Recruitment\Models\Vacancy;
use App\Modules\Recruitment\Support\RecruitmentFiles;
use App\Modules\Recruitment\Support\StoredFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

/**
 * RH adds a candidate to the first stage of a vacancy that is not closed: a referral, someone from a job fair, a CV that
 * came by email. Where they came from is always said; an employee of the company comes in as internal, with the internal
 * source. A person already in this vacancy's process is a field error; one known to the company keeps their name, and one
 * blocked is unblocked as Apply does. The CV, if any, is stored first and read in the queue. The person is then emailed the
 * privacy notice with their personal link; until it leaves, no AI assesses them.
 */
final readonly class AddCandidateManually
{
    public function __construct(private RecruitmentFiles $files, private Roster $roster) {}

    /**
     * @throws ValidationException when the vacancy is closed, the source or the employee is not of the company, the person
     *                             is already in the process, or the CV is not a PDF or Word file or has no room.
     */
    public function handle(Vacancy $vacancy, ManualApplicantData $data, int $by): Application
    {
        if ($vacancy->status === VacancyStatus::Closed) {
            throw ValidationException::withMessages(['vacancy' => 'Esta vacante está cerrada: ya no recibe candidatos.']);
        }

        $sourceId = $this->source($data);
        $cv = $this->storeCv($data, $vacancy->tenant_id);

        try {
            [$application, $fileId] = DB::transaction(fn (): array => $this->record($vacancy, $data, $sourceId, $cv, $by));
        } catch (Throwable $exception) {
            if ($cv !== null) {
                $this->files->delete($cv->path);
            }

            throw $exception;
        }

        if ($fileId !== null) {
            ExtractFileText::dispatch($vacancy->tenant_id, $fileId);
        }

        // The data came by another way: the privacy notice reaches the person now, at the first contact (LFPDPPP art. 15).
        SendPrivacyNotice::dispatch($vacancy->tenant_id, $application->id);

        Log::info('recruitment.candidate_added', ['application_id' => $application->id, 'vacancy_id' => $vacancy->id, 'internal' => $data->employeeId !== null, 'by' => $by]);

        return $application;
    }

    /** The internal source for an employee, who must still work in the company; else the one RH chose. */
    private function source(ManualApplicantData $data): string
    {
        if ($data->employeeId !== null) {
            if ($this->roster->find($data->employeeId)?->active !== true) {
                throw ValidationException::withMessages(['employee_id' => 'Esa persona ya no trabaja en la empresa.']);
            }

            return Source::system(SystemSource::InternalCandidate)->id;
        }

        $source = $data->sourceId === null ? null : Source::query()->whereNull('archived_at')->find($data->sourceId);

        return $source->id ?? throw ValidationException::withMessages(['source_id' => 'Elige de dónde llegó la persona.']);
    }

    private function storeCv(ManualApplicantData $data, string $tenantId): ?StoredFile
    {
        if ($data->cv === null) {
            return null;
        }

        try {
            return $this->files->put($data->cv, $tenantId, 'cv', 'cv');
        } catch (RuntimeException) {
            Log::warning('recruitment.candidate_file_refused', ['reason' => 'storage']);

            throw ValidationException::withMessages(['cv' => 'Tu plan no tiene espacio para este CV. Libera espacio o mejora tu plan.']);
        }
    }

    /** @return array{Application, string|null} the application and the id of its CV, if any */
    private function record(Vacancy $vacancy, ManualApplicantData $data, string $sourceId, ?StoredFile $cv, int $by): array
    {
        $now = now();
        // An employee is one candidate however they came (here or from their portal, maybe without an email).
        $candidate = ($data->employeeId === null ? null : Candidate::query()->where('employee_id', $data->employeeId)->first())
            ?? Candidate::query()->createOrFirst(['email' => mb_strtolower(trim($data->email)), 'possible_duplicate' => false], [
                'tenant_id' => $vacancy->tenant_id, 'name' => $data->name, 'mobile' => $data->mobile, 'employee_id' => $data->employeeId,
            ]);

        // A person whose data was cancelled at their request is not brought back: their fichas stay blocked until the retention
        // erases them, and they come in as a new one.
        if ($candidate->blocked_at !== null && $this->cancelledTheirData($candidate)) {
            $candidate = Candidate::query()->create([
                'tenant_id' => $vacancy->tenant_id, 'name' => $data->name, 'email' => mb_strtolower(trim($data->email)), 'mobile' => $data->mobile,
                // One ficha per employee: the cancelled one keeps theirs until it is erased.
                'employee_id' => $candidate->employee_id === null ? $data->employeeId : null, 'possible_duplicate' => true,
            ]);
        }

        // A person whose data was blocked comes back as Apply brings them back: unblocked, the retention clock started again.
        if ($candidate->blocked_at !== null) {
            $candidate->update(['blocked_at' => null, 'retention_starts_at' => $now]);
        }

        if (Application::query()->where('vacancy_id', $vacancy->id)->where('candidate_id', $candidate->id)->exists()) {
            throw ValidationException::withMessages(['email' => 'Esta persona ya está en el proceso de esta vacante.']);
        }

        $application = Application::query()->create([
            'tenant_id' => $vacancy->tenant_id, 'candidate_id' => $candidate->id, 'vacancy_id' => $vacancy->id,
            'pipeline_stage_id' => PipelineStage::query()->where('vacancy_id', $vacancy->id)->where('type', StageType::Applied)->valueOrFail('id'),
            'source_id' => $sourceId, 'employee_id' => $data->employeeId, 'answers' => [], 'disposition' => Disposition::Active, 'applied_at' => $now,
        ]);
        StageTransition::query()->create([
            'tenant_id' => $vacancy->tenant_id, 'vacancy_id' => $vacancy->id, 'application_id' => $application->id, 'event' => TransitionEvent::Applied, 'from_type' => null,
            'to_type' => StageType::Applied, 'to_stage_id' => $application->pipeline_stage_id, 'source_id' => $sourceId, 'actor_key' => "user:{$by}", 'occurred_at' => $now,
        ]);

        $file = $cv === null ? null : CandidateFile::query()->create([
            'tenant_id' => $vacancy->tenant_id, 'candidate_id' => $candidate->id, 'application_id' => $application->id, 'kind' => 'cv',
            'path' => $cv->path, 'mime' => $cv->mime, 'bytes' => $cv->bytes, 'original_name' => $cv->originalName, 'text_status' => 'pending',
        ]);

        return [$application, $file?->id];
    }

    /** Whether the person asked to cancel their data, from this ficha or another of their email: the cancellation blocks them all. */
    private function cancelledTheirData(Candidate $candidate): bool
    {
        $fichas = Candidate::query()->select('id')
            ->where(fn ($same) => $same->whereKey($candidate->id)->when($candidate->email !== null, fn ($query) => $query->orWhere('email', $candidate->email)));

        return DataRequest::query()->whereIn('candidate_id', $fichas)->where('outcome', 'cancelled')->exists();
    }
}
