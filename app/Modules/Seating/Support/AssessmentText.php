<?php

declare(strict_types=1);

namespace App\Modules\Seating\Support;

use App\Modules\Instruments\Contracts\SeatingAssessment;
use App\Modules\Seating\Models\RiskAssessment;

/**
 * The assessment as the Comisión signs it (spec «Firma por documento» §7): the eleven items of the registry of Quinta C, the
 * seven conditions of Quinta D with the option chosen, the total, the level and the edition of the DOF's tables. Only what
 * the assessment and its frozen facts say, never the clock, so the text read, the text found again at the signature and the
 * text the action freezes are the same.
 */
final readonly class AssessmentText
{
    public function __construct(private AssessmentSnapshot $snapshot, private SeatingAssessment $instrument) {}

    /**
     * @param  array<string, mixed>  $facts  as `AssessmentSnapshot::capture` freezes them
     */
    public function of(RiskAssessment $assessment, array $facts, int $score, string $level): string
    {
        $definition = $this->instrument->definition();
        $registry = array_map(fn (array $fact): string => "{$fact['numeral']}. {$fact['label']}: {$fact['value']}", $this->snapshot->facts($facts, $assessment->verified_on, $assessment->other_aspects));
        $conditions = [];

        foreach ($definition->conditions as $condition) {
            // Signed only with the seven given, so a missing one never reaches a signature.
            $points = $assessment->scores[$condition->key] ?? 0;
            $conditions[] = "{$condition->letter}. {$condition->title}: {$points} — ".($condition->options[$points] ?? '');
        }

        return implode("\n\n", [
            implode("\n", ['Registro de la evaluación (Quinta C)', ...$registry]),
            implode("\n", ['Condicionantes (Quinta D)', ...$conditions]),
            implode("\n", ["Total: {$score} de 21", "Nivel de riesgo: {$level}", "Tablas del DOF: {$definition->version}"]),
        ]);
    }
}
