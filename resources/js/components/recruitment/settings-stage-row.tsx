import InputError from '@/components/humetria/input-error';
import SettingsStageButtons from '@/components/recruitment/settings-stage-buttons';
import SettingsStageTypeField from '@/components/recruitment/settings-stage-type-field';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { fixedStage } from '@/lib/recruitment/stages';
import type { RecruitmentStage, RecruitmentStageType } from '@/types';

/**
 * One stage of the pipeline in its editor: its name, its type, whether the candidate hears of it, and the buttons to move
 * or remove it (never the postulación nor the contratación). What the form sends goes in its fields and hidden inputs.
 */
export default function SettingsStageRow({
    stage,
    index,
    tools,
}: {
    stage: RecruitmentStage;
    index: number;
    tools: {
        types: { value: RecruitmentStageType; label: string }[];
        last: number;
        onChange: (change: Partial<RecruitmentStage>) => void;
        onMove: (step: -1 | 1) => void;
        onRemove: () => void;
        /** What the server said of this stage's fields, by field. */
        errors: { name?: string | undefined; type?: string | undefined };
    };
}) {
    const fixed = fixedStage(stage);
    const id = `stage-${index}`;
    const place = `etapa ${index + 1}`;

    return (
        <li className="grid gap-3 rounded-lg border bg-card p-4 lg:grid-cols-[minmax(0,1fr)_200px_auto] lg:items-end">
            <div className="grid gap-2">
                <Label htmlFor={`${id}-name`}>Etapa {index + 1}</Label>
                <Input
                    id={`${id}-name`}
                    name={`stages[${index}][name]`}
                    maxLength={120}
                    value={stage.name}
                    onChange={(event) =>
                        tools.onChange({ name: event.target.value })
                    }
                    aria-invalid={tools.errors.name !== undefined || undefined}
                />
                <InputError message={tools.errors.name} />
            </div>
            <input
                type="hidden"
                name={`stages[${index}][type]`}
                value={stage.type}
            />
            <input
                type="hidden"
                name={`stages[${index}][notify_candidate]`}
                value={stage.notifyCandidate ? '1' : '0'}
            />
            <SettingsStageTypeField
                id={`${id}-type`}
                value={stage.type}
                field={{
                    types: tools.types,
                    fixed,
                    onChange: (type) => tools.onChange({ type }),
                    error: tools.errors.type,
                }}
            />
            <SettingsStageButtons
                place={place}
                locked={{
                    up: fixed || index <= 1,
                    down: fixed || index >= tools.last - 1,
                    remove: fixed,
                }}
                on={{ move: tools.onMove, remove: tools.onRemove }}
            />
            <div className="flex items-center gap-3 lg:col-span-3">
                <Checkbox
                    id={`${id}-notify`}
                    checked={stage.notifyCandidate}
                    onCheckedChange={(checked) =>
                        tools.onChange({ notifyCandidate: checked === true })
                    }
                />
                <Label htmlFor={`${id}-notify`}>
                    Avisar al candidato por correo cuando llegue aquí
                </Label>
            </div>
        </li>
    );
}
