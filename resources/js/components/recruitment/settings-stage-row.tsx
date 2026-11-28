import { ArrowDown, ArrowUp, Trash2 } from 'lucide-react';
import SettingsStageTypeField from '@/components/recruitment/settings-stage-type-field';
import { Button } from '@/components/ui/button';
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
    };
}) {
    const fixed = fixedStage(stage);
    const id = `stage-${index}`;
    const place = `etapa ${index + 1}`;

    return (
        <li className="grid gap-3 rounded-xl border p-4 sm:grid-cols-[minmax(0,1fr)_200px_auto] sm:items-end">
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
                />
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
                }}
            />
            <div className="flex items-center gap-1">
                <Button
                    type="button"
                    variant="ghost"
                    size="icon"
                    aria-label={`Subir ${place}`}
                    disabled={fixed || index <= 1}
                    onClick={() => tools.onMove(-1)}
                >
                    <ArrowUp />
                </Button>
                <Button
                    type="button"
                    variant="ghost"
                    size="icon"
                    aria-label={`Bajar ${place}`}
                    disabled={fixed || index >= tools.last - 1}
                    onClick={() => tools.onMove(1)}
                >
                    <ArrowDown />
                </Button>
                <Button
                    type="button"
                    variant="ghost"
                    size="icon"
                    aria-label={`Quitar ${place}`}
                    disabled={fixed}
                    onClick={tools.onRemove}
                >
                    <Trash2 />
                </Button>
            </div>
            <div className="flex items-center gap-3 sm:col-span-3">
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
