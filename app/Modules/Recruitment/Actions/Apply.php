<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Actions;

use App\Modules\Recruitment\Enums\ConsentPurpose;
use App\Modules\Recruitment\Enums\Disposition;
use App\Modules\Recruitment\Enums\StageType;
use App\Modules\Recruitment\Enums\SystemSource;
use App\Modules\Recruitment\Enums\TransitionEvent;
use App\Modules\Recruitment\Jobs\ApplicationReceived;
use App\Modules\Recruitment\Jobs\ExtractFileText;
use App\Modules\Recruitment\Models\Application;
use App\Modules\Recruitment\Models\Candidate;
use App\Modules\Recruitment\Models\CandidateConsent;
use App\Modules\Recruitment\Models\CandidateFile;
use App\Modules\Recruitment\Models\PipelineStage;
use App\Modules\Recruitment\Models\RecruitmentSetting;
use App\Modules\Recruitment\Models\Source;
use App\Modules\Recruitment\Models\StageTransition;
use App\Modules\Recruitment\Models\Vacancy;
use App\Modules\Recruitment\Models\VacancyQuestion;
use App\Modules\Recruitment\Support\ApplicantData;
use App\Modules\Recruitment\Support\ApplicantFiles;
use App\Modules\Recruitment\Support\StoredFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * A person applies to a vacancy from its public page. The form proves nothing about who sends it (I2), so it never writes
 * onto a candidate the company already has: an email it knows becomes a new candidate, flagged as a possible duplicate, with
 * its own CV, consents and personal link, which RH merges (MergeCandidates). The known one keeps their CV, their
 * opposition to the AI, their link and, if blocked, their block. An email that already applied to this vacancy records
 * nothing more; one that withdrew it, or was blocked, applies anew. A knockout answer that does not pass is flagged, never rejected: a person decides. The text of the files is
 * read after the commit, in the queue.
 */
final readonly class Apply
{
    public function __construct(private ApplicantFiles $files) {}

    /**
     * @throws ValidationException when a file is not a PDF or a Word document, weighs over 10 MB, or the company has no room for it.
     */
    public function handle(Vacancy $vacancy, ApplicantData $data): Application
    {
        // A repeated application keeps the first as it came: nothing is stored, nobody is written to.
        $repeated = $this->earlier($vacancy, $data->email);

        if ($repeated !== null) {
            Log::info('recruitment.application_received', ['application_id' => $repeated->id, 'vacancy_id' => $vacancy->id, 'repeated' => true, 'knockout_failed' => $repeated->knockout_failed_at !== null]);

            return $repeated;
        }

        $stored = $this->files->store($data, $vacancy->tenant_id, withAttachments: true);

        try {
            [$application, $fileIds, $created] = DB::transaction(fn (): array => $this->record($vacancy, $data, $stored));
        } catch (Throwable $exception) {
            $this->files->discard($stored);

            throw $exception;
        }

        foreach ($fileIds as $fileId) {
            ExtractFileText::dispatch($vacancy->tenant_id, $fileId);
        }

        ApplicationReceived::dispatch($vacancy->tenant_id, $application->id);

        Log::info('recruitment.application_received', [
            'application_id' => $application->id, 'vacancy_id' => $vacancy->id, 'repeated' => ! $created, 'knockout_failed' => $application->knockout_failed_at !== null,
        ]);

        return $application;
    }

    /**
     * @param  array<string, StoredFile>  $stored
     * @return array{Application, list<string>, bool}
     */
    private function record(Vacancy $vacancy, ApplicantData $data, array $stored): array
    {
        $now = now();
        $candidate = $this->candidate($vacancy, $data);
        $sourceId = $data->sourceId ?? Source::system(SystemSource::CareersPage)->id;

        $application = Application::query()->createOrFirst(['candidate_id' => $candidate->id, 'vacancy_id' => $vacancy->id], [
            'tenant_id' => $vacancy->tenant_id,
            'pipeline_stage_id' => PipelineStage::query()->where('vacancy_id', $vacancy->id)->where('type', StageType::Applied)->valueOrFail('id'),
            'source_id' => $sourceId,
            'answers' => $data->answers,
            'disposition' => Disposition::Active,
            'knockout_failed_at' => $this->failsKnockout($vacancy, $data->answers) ? $now : null,
            'applied_at' => $now,
        ]);
        $created = $application->wasRecentlyCreated;
        $fileIds = [];
        $fileAnswers = [];

        foreach ($stored as $key => $file) {
            $row = CandidateFile::query()->create([
                'tenant_id' => $vacancy->tenant_id, 'candidate_id' => $candidate->id, 'application_id' => $application->id, 'kind' => $key === 'cv' ? 'cv' : 'attachment',
                'path' => $file->path, 'mime' => $file->mime, 'bytes' => $file->bytes, 'original_name' => $file->originalName, 'text_status' => 'pending',
            ]);
            $fileIds[] = $row->id;

            if ($key !== 'cv') {
                $fileAnswers[$key] = $row->id;
            }
        }

        if ($created) {
            if ($fileAnswers !== []) {
                $application->update(['answers' => [...$data->answers, ...$fileAnswers]]);
            }

            StageTransition::query()->create([
                'tenant_id' => $vacancy->tenant_id, 'vacancy_id' => $vacancy->id, 'application_id' => $application->id, 'event' => TransitionEvent::Applied, 'from_type' => null,
                'to_type' => StageType::Applied, 'to_stage_id' => $application->pipeline_stage_id, 'source_id' => $sourceId, 'actor_key' => 'candidate', 'occurred_at' => $now,
            ]);
        }

        $this->consents($vacancy, $candidate, $data);

        return [$application, $fileIds, $created];
    }

    /** The candidate of this email; when the company already has one, a new one flagged as its possible duplicate. */
    private function candidate(Vacancy $vacancy, ApplicantData $data): Candidate
    {
        $person = ['tenant_id' => $vacancy->tenant_id, 'name' => $data->name, 'mobile' => $data->mobile];
        $email = mb_strtolower(trim($data->email));
        $candidate = Candidate::query()->createOrFirst(['email' => $email, 'possible_duplicate' => false], $person);

        return $candidate->wasRecentlyCreated ? $candidate : Candidate::query()->create([...$person, 'email' => $email, 'possible_duplicate' => true]);
    }

    /**
     * The process, always; the talent pool when the person asked for it; WhatsApp when they ticked it and wrote a mobile;
     * and the notice of the AI when the form showed it: given if they let it be, revoked at once if they opposed (LFPDPPP 26
     * fr. II). Each with the version of the notice.
     */
    private function consents(Vacancy $vacancy, Candidate $candidate, ApplicantData $data): void
    {
        $setting = RecruitmentSetting::query()->firstOrFail();
        $now = now();
        $consent = fn (ConsentPurpose $purpose, bool $revoked = false): CandidateConsent => CandidateConsent::query()->create([
            'tenant_id' => $vacancy->tenant_id, 'candidate_id' => $candidate->id, 'purpose' => $purpose,
            'notice_version' => $setting->privacy_notice_version, 'given_at' => $now, 'revoked_at' => $revoked ? $now : null,
        ]);

        $consent(ConsentPurpose::Process);

        if ($data->talentPool) {
            $consent(ConsentPurpose::TalentPool);
        }

        if ($data->whatsApp && $data->mobile !== null) {
            $consent(ConsentPurpose::WhatsApp);
        }

        if ($vacancy->ai_enabled && $setting->ai_enabled) {
            $consent(ConsentPurpose::AiAssessmentNotice, revoked: $data->opposesAi);
        }
    }

    /** @param  array<string, string>  $answers */
    private function failsKnockout(Vacancy $vacancy, array $answers): bool
    {
        return VacancyQuestion::query()->where('vacancy_id', $vacancy->id)->where('knockout', true)->get()
            ->contains(fn (VacancyQuestion $question): bool => ! in_array($answers[$question->id] ?? null, is_array($question->knockout_answer) ? $question->knockout_answer : [], true));
    }

    /**
     * The application this email already made to the vacancy, by whichever of its candidates still in force. One the person
     * withdrew, or of a candidate the retention blocked, is not one: applying again is a new application. One rejected or
     * hired still is.
     */
    private function earlier(Vacancy $vacancy, string $email): ?Application
    {
        return Application::query()->where('vacancy_id', $vacancy->id)->where('disposition', '<>', Disposition::Withdrawn)
            ->whereIn('candidate_id', Candidate::query()->select('id')->whereNull('blocked_at')->where('email', mb_strtolower(trim($email))))
            ->first();
    }
}
