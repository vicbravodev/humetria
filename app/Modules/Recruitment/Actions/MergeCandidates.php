<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Actions;

use App\Actions\RecordAudit;
use App\Modules\Recruitment\Enums\ConsentPurpose;
use App\Modules\Recruitment\Models\Application;
use App\Modules\Recruitment\Models\Candidate;
use App\Modules\Recruitment\Models\CandidateAccessToken;
use App\Modules\Recruitment\Models\CandidateConsent;
use App\Modules\Recruitment\Models\CandidateFile;
use App\Modules\Recruitment\Models\DataRequest;
use App\Modules\Recruitment\Models\Vacancy;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * «Unir las dos candidaturas» (ruling R23): a person of the company who applied from outside with a personal email and again
 * as an employee is two candidates; and so is a public application that came with the email of a known candidate, flagged
 * as a possible duplicate (I2), which goes into the candidate with that email. Whatever the source brings, an opposition to
 * the AI of the target stays: the source's notices are revoked. The one from outside (`$source`) goes into the employee's (`$target`): its applications
 * (now the employee's), files, consents and ARCO requests move, its personal links stop opening, and it is deleted. The
 * history of each application travels with it (stage_transitions point at the application). The employee's keeps its name;
 * an email or phone it lacked comes from the other. Two applications to one vacancy, or two open ARCO requests of one kind,
 * cannot be one: that is refused before anything changes.
 */
final readonly class MergeCandidates
{
    public function __construct(private RecordAudit $audit) {}

    /**
     * @throws ValidationException on `into` when the target is blocked by the retention, is not an employee's candidate, the source is another employee's
     *                             or the same, or both applied to one vacancy or have an open ARCO request of one kind.
     */
    public function handle(Candidate $source, Candidate $target, int $by): void
    {
        $employeeId = $target->employee_id;
        $duplicate = $source->possible_duplicate && ! $target->possible_duplicate && $source->email !== null && $source->email === $target->email;
        $employee = $employeeId !== null && ($source->employee_id === null || $source->employee_id === $employeeId);

        if ($source->id === $target->id || ! ($duplicate || $employee)) {
            throw ValidationException::withMessages(['into' => 'Solo se une una candidatura con la de la persona de la empresa que es, o con la que tiene su correo.']);
        }

        $moved = DB::transaction(function () use ($source, $target, $employeeId): ?int {
            // Read again under the lock: a merge that ran a moment ago already deleted the source, and then nothing is left to do.
            $rows = Candidate::query()->whereKey([$source->id, $target->id])->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $source = $rows->get($source->id);
            $target = $rows->get($target->id) ?? throw new ModelNotFoundException;

            if ($source === null) {
                return null;
            }

            // Blocked by the retention, out of every list and waiting to be erased: a merge never brings them back.
            if ($target->blocked_at !== null) {
                throw ValidationException::withMessages(['into' => 'Esa candidatura está bloqueada por la retención: no se puede unir.']);
            }

            $this->refuseConflicts($source, $target);

            $moved = Application::query()->where('candidate_id', $source->id)->update(['candidate_id' => $target->id, 'employee_id' => $employeeId]);
            CandidateFile::query()->where('candidate_id', $source->id)->update(['candidate_id' => $target->id]);

            if ($target->opposesAi()) {
                CandidateConsent::query()->where('candidate_id', $source->id)->where('purpose', ConsentPurpose::AiAssessmentNotice)->whereNull('revoked_at')->update(['revoked_at' => now()]);
            }

            $this->keepLatestWhatsApp($source, $target);

            // A consent to WhatsApp is for the number the person wrote: it never passes to another the target keeps.
            if ($source->mobile !== ($target->mobile ?? $source->mobile)) {
                CandidateConsent::query()->where('candidate_id', $source->id)->where('purpose', ConsentPurpose::WhatsApp)->whereNull('revoked_at')->update(['revoked_at' => now()]);
            }

            CandidateConsent::query()->where('candidate_id', $source->id)->update(['candidate_id' => $target->id]);
            DataRequest::query()->where('candidate_id', $source->id)->update(['candidate_id' => $target->id]);
            CandidateAccessToken::query()->where('candidate_id', $source->id)->delete();

            $retention = max($source->retention_starts_at, $target->retention_starts_at);
            [$email, $mobile] = [$source->email, $source->mobile];
            $source->delete();

            $target->update([
                'email' => $target->email ?? $email,
                'mobile' => $target->mobile ?? $mobile,
                'retention_starts_at' => $retention,
            ]);
            $this->audit->handle('recruitment.candidates_merged', $target, ['merged_candidate_id' => $source->id, 'applications' => $moved]);

            return $moved;
        });

        if ($moved !== null) {
            Log::info('recruitment.candidates_merged', ['candidate_id' => $target->id, 'merged_candidate_id' => $source->id, 'applications' => $moved, 'by' => $by]);
        }
    }

    /**
     * The person's latest decision on WhatsApp, of either ficha, stands: when it was taking it back, a consent the other ficha
     * still had is revoked as of then; on the same instant the revocation wins. A later consent needs nothing: a valid row is a consent.
     */
    private function keepLatestWhatsApp(Candidate $source, Candidate $target): void
    {
        $both = fn () => CandidateConsent::query()->whereIn('candidate_id', [$source->id, $target->id])->where('purpose', ConsentPurpose::WhatsApp);
        $revokedAt = $both()->orderByRaw('coalesce(revoked_at, given_at) desc, revoked_at is not null desc')->first()?->revoked_at;

        if ($revokedAt !== null) {
            $both()->whereNull('revoked_at')->update(['revoked_at' => $revokedAt]);
        }
    }

    private function refuseConflicts(Candidate $source, Candidate $target): void
    {
        $shared = Application::query()->where('candidate_id', $source->id)
            ->whereIn('vacancy_id', Application::query()->select('vacancy_id')->where('candidate_id', $target->id))->value('vacancy_id');

        if (is_string($shared)) {
            $title = Vacancy::query()->whereKey($shared)->value('title');

            throw ValidationException::withMessages(['into' => 'Las dos candidaturas se postularon a «'.(is_string($title) ? $title : 'una vacante').'»: no se pueden unir.']);
        }

        $twice = DataRequest::query()->where('candidate_id', $source->id)->where('status', 'open')
            ->whereIn('type', DataRequest::query()->select('type')->where('candidate_id', $target->id)->where('status', 'open'))->exists();

        if ($twice) {
            throw ValidationException::withMessages(['into' => 'Las dos candidaturas tienen abierta una solicitud de datos del mismo tipo: respóndela antes de unirlas.']);
        }
    }
}
