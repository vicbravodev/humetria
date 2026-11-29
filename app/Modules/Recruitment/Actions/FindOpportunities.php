<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Actions;

use App\Modules\Recruitment\Agents\OpportunityAnalyst;
use App\Modules\Recruitment\Enums\VacancyStatus;
use App\Modules\Recruitment\Models\Application;
use App\Modules\Recruitment\Models\Interview;
use App\Modules\Recruitment\Models\JobCriterion;
use App\Modules\Recruitment\Models\KitQuestion;
use App\Modules\Recruitment\Models\PipelineStage;
use App\Modules\Recruitment\Models\Scorecard;
use App\Modules\Recruitment\Models\Vacancy;
use App\Modules\Recruitment\Support\RecruitmentAi;
use App\Modules\Recruitment\Support\VacancyText;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * «Áreas de oportunidad» of a closed vacancy: where its process got stuck and which criterion nobody evaluated. The AI
 * reads counts only (applications per stage and how they ended, scores per criterion): never a person, a note of a
 * scorecard nor an answer. Nothing is saved.
 */
final readonly class FindOpportunities
{
    public function __construct(private RecruitmentAi $ai, private VacancyText $text) {}

    /**
     * @return list<string>
     *
     * @throws ValidationException on `ai`
     */
    public function handle(Vacancy $vacancy): array
    {
        $this->ai->ensureOn($vacancy);

        if ($vacancy->status !== VacancyStatus::Closed) {
            throw RecruitmentAi::refusal('Las áreas de oportunidad se buscan al cerrar la vacante.');
        }

        $prompt = json_encode($this->counts($vacancy), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        $answer = $this->ai->ask(OpportunityAnalyst::make(), 'recruitment_opportunity_analyst', $this->ai->redact($prompt))['answer'];
        $findings = array_values(array_filter(array_map(RecruitmentAi::text(...), is_array($answer['findings'] ?? null) ? array_slice($answer['findings'], 0, 5) : [])));

        Log::info('recruitment.opportunities_found', ['vacancy_id' => $vacancy->id, 'findings' => count($findings)]);

        return $findings;
    }

    /** @return array{etapas: list<array<int|string, int|string>>, criterios: list<array{criterio: string, calificaciones: int}>} */
    private function counts(Vacancy $vacancy): array
    {
        $applications = Application::query()->where('vacancy_id', $vacancy->id)->get(['id', 'pipeline_stage_id', 'disposition']);
        $stages = PipelineStage::query()->where('vacancy_id', $vacancy->id)->orderBy('position')->get(['id', 'name']);
        $interviews = Interview::query()->whereIn('application_id', $applications->pluck('id')->all())->pluck('id')->all();
        $criterionOf = KitQuestion::query()->whereIn('job_criterion_id', JobCriterion::query()->select('id')->where('vacancy_id', $vacancy->id))->get(['id', 'job_criterion_id'])
            ->mapWithKeys(fn (KitQuestion $question): array => [$question->id => $question->job_criterion_id]);
        $scored = [];

        foreach (Scorecard::query()->whereIn('interview_id', $interviews)->whereNotNull('submitted_at')->get(['scores']) as $scorecard) {
            foreach (array_keys($scorecard->scores) as $question) {
                $criterion = $criterionOf->get($question);

                if ($criterion !== null) {
                    $scored[$criterion] = ($scored[$criterion] ?? 0) + 1;
                }
            }
        }

        return [
            'etapas' => array_values($stages->map(fn (PipelineStage $stage): array => [
                'etapa' => $stage->name,
                ...$applications->where('pipeline_stage_id', $stage->id)->countBy(fn (Application $application): string => $application->disposition->value)->all(),
            ])->all()),
            'criterios' => array_values($this->text->criteria($vacancy)->map(fn (JobCriterion $criterion): array => ['criterio' => $criterion->text, 'calificaciones' => $scored[$criterion->id] ?? 0])->all()),
        ];
    }
}
