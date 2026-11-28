<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Support;

use App\Modules\Recruitment\Enums\CriterionKind;
use App\Modules\Recruitment\Models\InterviewKit;
use App\Modules\Recruitment\Models\JobCriterion;
use App\Modules\Recruitment\Models\KitQuestion;
use App\Modules\Recruitment\Models\PipelineStage;
use App\Modules\Recruitment\Models\Vacancy;
use App\Modules\Recruitment\Models\VacancyQuestion;
use Illuminate\Support\Collection;

/**
 * A saved vacancy as the AI reads it: what HR wrote of the job, its criteria by number (1, 2…: a number the model cannot
 * garble the way it can a UUID) and, for the analysis, whether it has a range and what its kit asks. Never a candidate.
 * A phrase the analysis flagged is kept only while it is in what HR wrote, and counts as addressed once it is gone.
 */
final readonly class VacancyText
{
    /**
     * The criteria of the vacancy in order; the number the AI reads is the position in this list plus one.
     *
     * @return Collection<int, JobCriterion>
     */
    public function criteria(Vacancy $vacancy): Collection
    {
        return JobCriterion::query()->where('vacancy_id', $vacancy->id)->orderBy('position')->orderBy('id')->get(['id', 'text', 'kind', 'position']);
    }

    /** @param  Collection<int, JobCriterion>  $criteria */
    public function numbered(Collection $criteria): string
    {
        return implode("\n", $criteria->values()->map(fn (JobCriterion $criterion, int $index): string => ($index + 1).'. ['.($criterion->kind === CriterionKind::Required ? 'indispensable' : 'deseable')."] {$criterion->text}")->all());
    }

    /** What HR wrote of the job: its title, description, day to day and benefits. */
    public function profile(Vacancy $vacancy): string
    {
        return implode("\n", array_filter([
            "Puesto: {$vacancy->title}",
            $vacancy->description === null ? null : "Descripción: {$vacancy->description}",
            $vacancy->daily_tasks === [] ? null : "Día a día:\n- ".implode("\n- ", $vacancy->daily_tasks),
            $vacancy->benefits === [] ? null : "Prestaciones:\n- ".implode("\n- ", $vacancy->benefits),
            $vacancy->work_mode === null ? null : "Modalidad: {$vacancy->work_mode->value}",
        ]));
    }

    /** All the analysis reads: the profile, the criteria, the range, the application questions and the kit. */
    public function forAnalysis(Vacancy $vacancy): string
    {
        $criteria = $this->criteria($vacancy);
        $numbers = $criteria->values()->mapWithKeys(fn (JobCriterion $criterion, int $index): array => [$criterion->id => $index + 1]);
        $kit = $this->kit($vacancy);
        $questions = VacancyQuestion::query()->where('vacancy_id', $vacancy->id)->orderBy('position')->get(['text'])->map(fn (VacancyQuestion $question): string => $question->text)->all();

        return implode("\n\n", [
            $this->profile($vacancy),
            "Criterios:\n".($criteria->isEmpty() ? '(ninguno)' : $this->numbered($criteria)),
            'Rango salarial: '.($vacancy->salary_min_cents !== null && $vacancy->salary_max_cents !== null ? 'capturado' : 'sin rango'),
            "Preguntas de la postulación:\n".($questions === [] ? '(ninguna)' : '- '.implode("\n- ", $questions)),
            "Kit de entrevista:\n".($kit->isEmpty() ? '(sin preguntas)' : implode("\n", $kit->map(fn (KitQuestion $question): string => "- {$question->text} (evalúa el criterio ".($numbers[$question->job_criterion_id] ?? '?').')')->all())),
        ]);
    }

    /** The flagged phrases of the last analysis that are still in what HR wrote. */
    public function unaddressed(Vacancy $vacancy): int
    {
        $text = $this->written($vacancy);

        return count(array_filter($vacancy->ai_analysis['findings'] ?? [], fn (array $finding): bool => $finding['phrase'] !== null && self::contains($text, $finding['phrase'])));
    }

    /** Whether a flagged phrase is still in what HR wrote. */
    public function present(Vacancy $vacancy, string $phrase): bool
    {
        return self::contains($this->written($vacancy), $phrase);
    }

    /** Whether `$phrase` is in `$text`, regardless of case and of how the blanks between words run. */
    private static function contains(string $text, string $phrase): bool
    {
        $phrase = self::normal($phrase);

        return $phrase !== '' && str_contains(self::normal($text), $phrase);
    }

    /** What HR wrote that the analysis reads: the profile, the criteria, the application questions and the kit. */
    private function written(Vacancy $vacancy): string
    {
        return implode("\n", [
            $this->profile($vacancy),
            $this->criteria($vacancy)->pluck('text')->implode("\n"),
            VacancyQuestion::query()->where('vacancy_id', $vacancy->id)->pluck('text')->implode("\n"),
            $this->kit($vacancy)->pluck('text')->implode("\n"),
        ]);
    }

    /** @return Collection<int, KitQuestion> the questions of the kits of its interview stages, in order */
    private function kit(Vacancy $vacancy): Collection
    {
        $stages = PipelineStage::query()->select('id')->where('vacancy_id', $vacancy->id);

        return KitQuestion::query()->whereIn('interview_kit_id', InterviewKit::query()->select('id')->whereIn('pipeline_stage_id', $stages))->orderBy('position')->get(['job_criterion_id', 'text']);
    }

    private static function normal(string $text): string
    {
        return mb_strtolower(trim(preg_replace('/\s+/u', ' ', $text) ?? $text));
    }
}
