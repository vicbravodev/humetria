import { Badge } from '@/components/ui/badge';
import type { RecruitmentPipeline, RecruitmentStageType } from '@/types';

/** The stages of the pipeline in order, for whoever only reads. */
export default function SettingsStageList({
    pipeline,
    stageTypes,
}: {
    pipeline: RecruitmentPipeline;
    stageTypes: { value: RecruitmentStageType; label: string }[];
}) {
    return (
        <ol
            aria-label={`Etapas de ${pipeline.name}`}
            className="grid max-w-[720px] gap-2 card p-6"
        >
            {pipeline.stages.map((stage, index) => (
                <li
                    key={`${index}-${stage.name}`}
                    className="flex items-center justify-between gap-4 border-b py-2 last:border-b-0"
                >
                    <span className="font-medium">
                        <span className="text-muted-foreground tabular-nums">
                            {index + 1}.
                        </span>{' '}
                        {stage.name}
                    </span>
                    <Badge variant="outline">
                        {
                            stageTypes.find((type) => type.value === stage.type)
                                ?.label
                        }
                    </Badge>
                </li>
            ))}
        </ol>
    );
}
