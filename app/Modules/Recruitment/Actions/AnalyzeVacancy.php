<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Actions;

use App\Modules\Recruitment\Agents\VacancyAnalyst;
use App\Modules\Recruitment\Models\Vacancy;
use App\Modules\Recruitment\Support\LiteralText;
use App\Modules\Recruitment\Support\RecruitmentAi;
use App\Modules\Recruitment\Support\VacancyText;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * «Analizar vacante»: the saved vacancy read for its gaps and for the phrases that discriminate (LFT 133, NMX-R-025
 * §5.3.3.2.2), each with its reason. A flagged phrase that is not in what HR wrote, whole words (LiteralText), keeps its
 * reason without the phrase: the AI cannot point at what is not there, nor at the labels the code adds («sin rango»). A finding about a criterion keeps which one, and for a vague
 * one the rewrite the AI proposes: the editor offers «Quitar la frase», «Reescribir criterio» or «Quitar criterio», and HR saves. The last analysis stays on the vacancy, so publishing can tell whether its phrases were addressed (R5).
 */
final readonly class AnalyzeVacancy
{
    public function __construct(private RecruitmentAi $ai, private VacancyText $text) {}

    /** @throws ValidationException on `ai` */
    public function handle(Vacancy $vacancy): void
    {
        $this->ai->ensureOn($vacancy);
        $sent = $this->ai->redact($this->text->forAnalysis($vacancy));
        $answer = $this->ai->ask(VacancyAnalyst::make(), 'recruitment_vacancy_analyst', $sent)['answer'];
        $written = $this->text->written($vacancy);
        $criteria = $this->text->criteria($vacancy)->values();
        $findings = [];

        foreach (RecruitmentAi::rows($answer['findings'] ?? null) as $row) {
            $phrase = RecruitmentAi::text($row['phrase'] ?? null);
            $message = RecruitmentAi::text($row['message'] ?? null);

            if ($message !== '') {
                $number = $row['criterion'] ?? null;
                // The criterion it is about, by its number; with it, the rewrite HR may put in its place.
                $criterion = is_int($number) ? $criteria->get($number - 1) : null;
                $suggestion = mb_substr(RecruitmentAi::text($row['suggestion'] ?? null), 0, 300);
                $findings[] = [
                    // A phrase that is not in what HR wrote is not pointed at, but its reason stays to read.
                    'phrase' => LiteralText::mentioned($written, $phrase) ? $phrase : null, 'message' => $message,
                    'criterion_id' => $criterion?->id, 'suggestion' => $criterion === null || $suggestion === '' ? null : $suggestion,
                ];
            }
        }

        $vacancy->update(['ai_analysis' => ['analyzed_at' => CarbonImmutable::now()->toIso8601String(), 'findings' => $findings]]);

        Log::info('recruitment.vacancy_analyzed', ['vacancy_id' => $vacancy->id, 'findings' => count($findings), 'phrases' => count(array_filter(array_column($findings, 'phrase')))]);
    }
}
