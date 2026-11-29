<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Actions;

use App\Modules\Organization\Contracts\Roster;
use App\Modules\Organization\Data\RosterEntry;
use App\Modules\Recruitment\Enums\ConsentPurpose;
use App\Modules\Recruitment\Enums\Disposition;
use App\Modules\Recruitment\Enums\StageType;
use App\Modules\Recruitment\Enums\SystemSource;
use App\Modules\Recruitment\Enums\TransitionEvent;
use App\Modules\Recruitment\Jobs\ApplicationReceived;
use App\Modules\Recruitment\Models\Application;
use App\Modules\Recruitment\Models\Candidate;
use App\Modules\Recruitment\Models\CandidateConsent;
use App\Modules\Recruitment\Models\PipelineStage;
use App\Modules\Recruitment\Models\RecruitmentSetting;
use App\Modules\Recruitment\Models\Source;
use App\Modules\Recruitment\Models\StageTransition;
use App\Modules\Recruitment\Models\Vacancy;
use App\Modules\Recruitment\Support\HiringScope;
use App\Modules\Recruitment\Support\InternalVacancies;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * A person of the company applies from «Vacantes internas» with one click (design §5.1): the name and the email come from
 * the roster, the candidate is the one linked to them (or the one with their email, then linked), and the source is
 * «Candidato interno». Applying twice changes nothing. They saw the privacy notice on the page, so its version is recorded;
 * the notice of the AI only when they have an email, the way to their personal link where they can oppose it. Nobody but the
 * person hears of it: their current manager sees it only from the team of that same vacancy (HiringScope).
 */
final readonly class ApplyInternally
{
    public function __construct(private Roster $roster) {}

    /**
     * @throws ValidationException when the vacancy takes no internal applications now, the person no longer works in the
     *                             company, or their email belongs to the candidate of someone else.
     */
    public function handle(Vacancy $vacancy, string $employeeId): Application
    {
        if (! InternalVacancies::open()->whereKey($vacancy->id)->exists()) {
            throw ValidationException::withMessages(['vacancy' => 'Esta vacante ya no recibe postulaciones.']);
        }

        $person = $this->roster->find($employeeId);

        if ($person?->active !== true) {
            throw ValidationException::withMessages(['vacancy' => 'Solo la gente de la empresa se postula aquí.']);
        }

        [$application, $created] = DB::transaction(function () use ($vacancy, $person): array {
            // One candidate per person: two clicks at once wait for each other here.
            DB::select('select pg_advisory_xact_lock(hashtext(?))', ["recruitment_internal_candidate:{$person->id}"]);

            return $this->record($vacancy, $person);
        });

        if ($created) {
            ApplicationReceived::dispatch($vacancy->tenant_id, $application->id);
        }

        Log::info('recruitment.internal_application_received', ['application_id' => $application->id, 'vacancy_id' => $vacancy->id, 'repeated' => ! $created]);

        return $application;
    }

    /** @return array{Application, bool} */
    private function record(Vacancy $vacancy, RosterEntry $person): array
    {
        $now = now();
        $candidate = $this->candidate($vacancy, $person);
        $sourceId = Source::system(SystemSource::InternalCandidate)->id;
        $application = Application::query()->createOrFirst(['candidate_id' => $candidate->id, 'vacancy_id' => $vacancy->id], [
            'tenant_id' => $vacancy->tenant_id,
            'pipeline_stage_id' => PipelineStage::query()->where('vacancy_id', $vacancy->id)->where('type', StageType::Applied)->valueOrFail('id'),
            'source_id' => $sourceId, 'employee_id' => $person->id, 'answers' => [], 'disposition' => Disposition::Active, 'applied_at' => $now,
        ]);

        if (! $application->wasRecentlyCreated) {
            return [$application, false];
        }

        StageTransition::query()->create([
            'tenant_id' => $vacancy->tenant_id, 'vacancy_id' => $vacancy->id, 'application_id' => $application->id, 'event' => TransitionEvent::Applied, 'from_type' => null,
            'to_type' => StageType::Applied, 'to_stage_id' => $application->pipeline_stage_id, 'source_id' => $sourceId, 'actor_key' => HiringScope::key($person->id), 'occurred_at' => $now,
        ]);

        $setting = RecruitmentSetting::query()->firstOrFail();
        $consent = fn (ConsentPurpose $purpose): CandidateConsent => CandidateConsent::query()->create([
            'tenant_id' => $vacancy->tenant_id, 'candidate_id' => $candidate->id, 'purpose' => $purpose,
            'notice_version' => $setting->privacy_notice_version, 'given_at' => $now, 'revoked_at' => null,
        ]);
        $consent(ConsentPurpose::Process);

        // The page showed the line of the AI only to whom has an email in the roster (InternalVacancies).
        if ($person->email !== null && $candidate->email !== null && $vacancy->ai_enabled && $setting->ai_enabled) {
            $consent(ConsentPurpose::AiAssessmentNotice);
        }

        return [$application, true];
    }

    /** Never their name or phone overwritten: a known candidate keeps what they gave. */
    private function candidate(Vacancy $vacancy, RosterEntry $person): Candidate
    {
        $candidate = Candidate::query()->where('employee_id', $person->id)->first()
            ?? ($person->email === null ? null : Candidate::query()->where('email', mb_strtolower(trim($person->email)))->where('possible_duplicate', false)->first());

        if ($candidate !== null && $candidate->employee_id !== null && $candidate->employee_id !== $person->id) {
            throw ValidationException::withMessages(['vacancy' => 'No pudimos registrar su postulación. Pida ayuda a Recursos Humanos.']);
        }

        $candidate ??= Candidate::query()->create([
            'tenant_id' => $vacancy->tenant_id, 'name' => $person->name, 'email' => $person->email, 'mobile' => $person->mobile, 'employee_id' => $person->id,
        ]);
        if ($candidate->employee_id === null) {
            // Linked by their email: their earlier applications are theirs too, as MarkCandidateInternal leaves them.
            Application::query()->where('candidate_id', $candidate->id)->update(['employee_id' => $person->id]);
        }

        $candidate->employee_id = $person->id;

        // A person whose data was blocked comes back as Apply brings them back: unblocked, the retention clock started again.
        if ($candidate->blocked_at !== null) {
            $candidate->blocked_at = null;
            $candidate->retention_starts_at = now();
        }

        $candidate->save();

        return $candidate;
    }
}
