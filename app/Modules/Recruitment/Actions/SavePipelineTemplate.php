<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Actions;

use App\Modules\Recruitment\Enums\StageType;
use App\Modules\Recruitment\Models\PipelineStage;
use App\Modules\Recruitment\Models\PipelineTemplate;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * The stages of a pipeline of the company, in order. It always starts with the one postulación and ends with the one
 * contratación: the metrics read stages by type. The stages are written again whole; a vacancy keeps the copy it made.
 */
final readonly class SavePipelineTemplate
{
    /**
     * @param  list<array{name: string, type: StageType, notifyCandidate: bool}>  $stages
     *
     * @throws ValidationException
     */
    public function handle(string $templateId, string $name, array $stages): PipelineTemplate
    {
        $template = PipelineTemplate::query()->findOrFail($templateId);
        $types = array_column($stages, 'type');
        $count = fn (StageType $type): int => count(array_keys($types, $type, true));

        $error = match (true) { // @pest-mutate-ignore: TrueToFalse
            $count(StageType::Applied) !== 1 || $count(StageType::Hired) !== 1 => 'El proceso lleva exactamente una etapa de postulación y una de contratación.',
            $types[0] !== StageType::Applied || $types[count($types) - 1] !== StageType::Hired => 'El proceso empieza con la postulación y termina con la contratación.',
            default => null,
        };

        if ($error !== null) {
            throw ValidationException::withMessages(['stages' => $error]);
        }

        DB::transaction(function () use ($template, $name, $stages): void {
            $template->update(['name' => trim($name)]);
            PipelineStage::query()->where('pipeline_template_id', $template->id)->delete();

            foreach ($stages as $position => $stage) {
                PipelineStage::query()->create([
                    'tenant_id' => $template->tenant_id, 'pipeline_template_id' => $template->id, 'name' => trim($stage['name']),
                    'type' => $stage['type'], 'position' => $position, 'notify_candidate' => $stage['notifyCandidate'],
                ]);
            }
        });
        Log::info('recruitment.pipeline_saved', ['pipeline_template_id' => $template->id, 'stages' => count($stages)]);

        return $template;
    }
}
