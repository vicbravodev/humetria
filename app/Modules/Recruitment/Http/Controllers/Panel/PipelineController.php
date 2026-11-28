<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Http\Controllers\Panel;

use App\Modules\Recruitment\Actions\AddCandidateManually;
use App\Modules\Recruitment\Actions\EnsureRecruitmentDefaults;
use App\Modules\Recruitment\Actions\MoveApplication;
use App\Modules\Recruitment\Actions\RejectApplications;
use App\Modules\Recruitment\Enums\VacancyStatus;
use App\Modules\Recruitment\Http\Requests\AddCandidateRequest;
use App\Modules\Recruitment\Http\Requests\MoveApplicationsRequest;
use App\Modules\Recruitment\Http\Requests\RejectApplicationsRequest;
use App\Modules\Recruitment\Models\Application;
use App\Modules\Recruitment\Models\Candidate;
use App\Modules\Recruitment\Models\PipelineStage;
use App\Modules\Recruitment\Models\Vacancy;
use App\Modules\Recruitment\Support\PipelineBoard;
use App\Modules\Recruitment\Support\RecruitmentAi;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The process of a vacancy: whoever sees recruitment reads its board; whoever reviews candidates moves them, rejects them
 * with a reason and adds them by hand. A vacancy of another company is a 404, and an application of another vacancy a
 * field error.
 */
final readonly class PipelineController
{
    public function show(Request $request, mixed $tenant, string $vacancy, PipelineBoard $board, EnsureRecruitmentDefaults $defaults, RecruitmentAi $ai): Response
    {
        Gate::authorize('view-recruitment');
        $defaults->handle();
        $model = Vacancy::query()->findOrFail($vacancy);

        return Inertia::render('recruitment/vacancy', [
            ...$board->show(
                $model,
                $request->string('view')->toString(),
                $request->string('q')->trim()->limit(100, '')->toString(),
                $request->boolean('knockout'),
                $request->string('stage')->toString(),
                min(1000, $request->integer('page', 1)),
                Gate::allows('review-candidates'),
            ),
            'canReview' => Gate::allows('review-candidates'),
            'canManage' => Gate::allows('manage-vacancies'),
            // «Áreas de oportunidad», once the vacancy is closed, for whoever manages vacancies where the AI is on.
            'aiOpportunities' => $model->status === VacancyStatus::Closed && Gate::allows('manage-vacancies') && $ai->on($model),
        ]);
    }

    public function move(MoveApplicationsRequest $request, mixed $tenant, string $vacancy, MoveApplication $move): RedirectResponse
    {
        $model = Vacancy::query()->findOrFail($vacancy);
        $stage = PipelineStage::query()->find($request->stageId()) ?? throw ValidationException::withMessages(['stage_id' => 'Esa etapa no es de esta vacante.']);
        $applications = $this->applications($model, $request->applicationIds());
        $by = $this->userId($request);

        DB::transaction(function () use ($applications, $stage, $move, $by): void {
            foreach ($applications as $application) {
                $move->handle($application, $stage, $by);
            }
        });

        $count = count($applications);

        return $this->done($count === 1 ? "1 postulación movida a {$stage->name}." : "{$count} postulaciones movidas a {$stage->name}.");
    }

    public function reject(RejectApplicationsRequest $request, mixed $tenant, string $vacancy, RejectApplications $reject): RedirectResponse
    {
        $model = Vacancy::query()->findOrFail($vacancy);
        $count = $reject->handle($model, array_map(fn (Application $application): string => $application->id, $this->applications($model, $request->applicationIds())), $request->reasonId(), $this->userId($request));

        return $this->done(match ($count) {
            0 => 'Ninguna de esas postulaciones seguía en el proceso.',
            1 => '1 postulación rechazada.',
            default => "{$count} postulaciones rechazadas.",
        });
    }

    public function store(AddCandidateRequest $request, mixed $tenant, string $vacancy, AddCandidateManually $add): RedirectResponse
    {
        $application = $add->handle(Vacancy::query()->findOrFail($vacancy), $request->applicant(), $this->userId($request));
        $candidate = Candidate::query()->findOrFail($application->candidate_id);
        $stage = PipelineStage::query()->findOrFail($application->pipeline_stage_id);

        return $this->done("{$candidate->name} está en {$stage->name}.");
    }

    /**
     * The applications chosen, all of them of this vacancy.
     *
     * @param  list<string>  $ids
     * @return list<Application>
     */
    private function applications(Vacancy $vacancy, array $ids): array
    {
        $applications = Application::query()->where('vacancy_id', $vacancy->id)->whereIn('id', $ids)->get(['id', 'tenant_id', 'vacancy_id', 'pipeline_stage_id', 'source_id', 'disposition']);

        if ($applications->count() !== count($ids)) {
            throw ValidationException::withMessages(['application_ids' => 'Alguna de esas postulaciones no es de esta vacante.']);
        }

        return array_values($applications->all());
    }

    private function userId(Request $request): int
    {
        return $request->user()->id ?? abort(403);
    }

    private function done(string $message): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return back();
    }
}
