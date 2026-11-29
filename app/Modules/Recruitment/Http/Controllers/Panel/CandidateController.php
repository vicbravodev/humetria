<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Http\Controllers\Panel;

use App\Actions\RecordAudit;
use App\Modules\Onboarding\Contracts\OnboardingFileOf;
use App\Modules\Organization\Contracts\Roster;
use App\Modules\Organization\Data\RosterEntry;
use App\Modules\Organization\Data\RosterQuery;
use App\Modules\Recruitment\Actions\AssessCandidate;
use App\Modules\Recruitment\Actions\MarkCandidateInternal;
use App\Modules\Recruitment\Actions\MergeCandidates;
use App\Modules\Recruitment\Enums\Disposition;
use App\Modules\Recruitment\Http\Requests\MarkCandidateInternalRequest;
use App\Modules\Recruitment\Http\Requests\MergeCandidatesRequest;
use App\Modules\Recruitment\Models\Application;
use App\Modules\Recruitment\Models\Candidate;
use App\Modules\Recruitment\Models\CandidateFile;
use App\Modules\Recruitment\Models\Vacancy;
use App\Modules\Recruitment\Support\CandidateProfile;
use App\Modules\Recruitment\Support\CandidateTextCleaner;
use App\Modules\Recruitment\Support\RecruitmentAi;
use App\Modules\Recruitment\Support\RecruitmentFiles;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The page of a candidate, only for whoever reviews candidates: every look and every download of a file goes to the audit
 * trail. A blocked candidate (retention) and one of another company are a 404.
 */
final readonly class CandidateController
{
    public const int EMPLOYEES = 20;

    public function show(Request $request, mixed $tenant, string $candidate, CandidateProfile $profile, RecordAudit $audit, RecruitmentAi $ai, CandidateTextCleaner $cleaner, OnboardingFileOf $files): Response
    {
        Gate::authorize('review-candidates');
        $model = $this->candidate($candidate);
        $focus = $profile->focus($model, $request->string('application')->toString());

        $audit->handle('recruitment.candidate_viewed', $model, ['application_id' => $focus?->id]);

        return Inertia::render('recruitment/candidate', [
            ...$profile->show($model, $focus, 'user:'.($request->user()->id ?? abort(403))),
            // «Unir las dos candidaturas», offered when marking as internal an employee who already has one, and on a possible duplicate.
            'canMerge' => Gate::allows('manage-candidate-privacy'),
            // A public application that came with the email of a known candidate (I2): whose, for RH to merge it.
            'duplicateOf' => $model->possible_duplicate ? Candidate::query()->where('email', $model->email)->where('possible_duplicate', false)->whereNull('blocked_at')->first(['id', 'name'])?->only(['id', 'name']) : null,
            // «Hacer oferta», for whoever makes offers.
            'canOffer' => Gate::allows('manage-vacancies'),
            'today' => now(config()->string('app.display_timezone'))->toDateString(),
            // «Evaluar con IA» of the application in focus: `ready`, or why not (`off`, `opposed`, `notice`, `unreadable`).
            // «Ver expediente de ingreso» of a hire, for whoever sees onboarding: the step that follows hiring.
            'onboardingUrl' => $this->onboarding($tenant, $focus, $files),
            'aiAssess' => $focus === null ? null : ($ai->on(Vacancy::query()->findOrFail($focus->vacancy_id)) ? AssessCandidate::reading($model, $cleaner)['state'] : 'off'),
        ]);
    }

    private function onboarding(mixed $tenant, ?Application $focus, OnboardingFileOf $files): ?string
    {
        if ($focus?->disposition !== Disposition::Hired || $focus->employee_id === null || ! Gate::allows('view-onboarding')) {
            return null;
        }

        $file = $files->employee($focus->employee_id);

        return $file === null ? null : route('tenant.onboarding.files.show', [$tenant, $file]);
    }

    /** A CV or an attachment of this candidate, always as a download; a signed offer letter goes out with its offer (OfferController::letter). */
    public function file(mixed $tenant, string $candidate, string $file, RecruitmentFiles $files, RecordAudit $audit): StreamedResponse
    {
        Gate::authorize('review-candidates');
        $model = CandidateFile::query()->where('candidate_id', $this->candidate($candidate)->id)->whereIn('kind', ['cv', 'attachment'])
            ->findOrFail($file, ['id', 'tenant_id', 'kind', 'path', 'original_name']);

        if ($model->kind === 'cv') {
            $audit->handle('recruitment.cv_downloaded', $model, ['kind' => 'cv']);
        } else {
            $audit->handle('recruitment.attachment_downloaded', $model, ['kind' => 'attachment']);
        }

        return $files->stream($model->path, $model->original_name);
    }

    public function internal(MarkCandidateInternalRequest $request, mixed $tenant, string $candidate, MarkCandidateInternal $mark): RedirectResponse
    {
        $model = $this->candidate($candidate);
        $mark->handle($model, $request->employeeId(), $request->user()->id ?? abort(403));

        Inertia::flash('toast', ['type' => 'success', 'message' => "{$model->name} quedó como empleado interno."]);

        return back();
    }

    /** «Unir las dos candidaturas»: this candidate goes into the employee's; the page then shows that one. */
    public function merge(MergeCandidatesRequest $request, mixed $tenant, string $candidate, MergeCandidates $merge): RedirectResponse
    {
        $target = Candidate::query()->findOrFail($request->into());
        $source = Candidate::query()->whereNull('blocked_at')->find($candidate);

        // Already joined (a second click): its page now is the employee's.
        if ($source !== null) {
            $merge->handle($source, $target, $request->user()->id ?? abort(403));
            Inertia::flash('toast', ['type' => 'success', 'message' => 'Se unieron las dos candidaturas.']);
        }

        return to_route('tenant.recruitment.candidates.show', [$tenant, $target->id]);
    }

    /**
     * The active people of the company by name, a few at a time, for «Marcar como empleado interno»: the name only.
     *
     * @return list<array{value: string, label: string}>
     */
    public function employees(Request $request, Roster $roster): array
    {
        Gate::authorize('review-candidates');
        $query = new RosterQuery(search: $request->string('q')->trim()->limit(100, '')->toString(), activeOnly: true);

        return array_values(array_map(fn (RosterEntry $entry): array => ['value' => $entry->id, 'label' => $entry->name], $roster->page($query, self::EMPLOYEES)->items()));
    }

    private function candidate(string $id): Candidate
    {
        return Candidate::query()->whereNull('blocked_at')->findOrFail($id);
    }
}
