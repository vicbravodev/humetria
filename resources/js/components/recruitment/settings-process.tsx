import { Form } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { useState } from 'react';
import InputError from '@/components/humetria/input-error';
import SettingsStageList from '@/components/recruitment/settings-stage-list';
import SettingsStageRow from '@/components/recruitment/settings-stage-row';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import {
    addStage,
    changeStage,
    moveStage,
    removeStage,
} from '@/lib/recruitment/stages';
import { update } from '@/routes/tenant/recruitment/settings/pipelines';
import type { RecruitmentPipeline, RecruitmentStageType } from '@/types';

/**
 * The stages a new vacancy copies: always from the postulación to the contratación. Whoever only reads sees them in order;
 * a vacancy that already exists keeps its own.
 */
export default function SettingsProcess({
    pipeline,
    stageTypes,
    canManage,
}: {
    pipeline: RecruitmentPipeline;
    stageTypes: { value: RecruitmentStageType; label: string }[];
    canManage: boolean;
}) {
    const tenantSlug = useTenantSlug();
    const [stages, setStages] = useState(pipeline.stages);

    if (!canManage) {
        return (
            <SettingsStageList pipeline={pipeline} stageTypes={stageTypes} />
        );
    }

    return (
        <Form
            {...update.form({ tenant: tenantSlug, template: pipeline.id })}
            options={{ preserveScroll: true }}
            className="grid max-w-[960px] gap-6"
        >
            {({ processing, errors }) => (
                <>
                    <div className="grid max-w-sm gap-2">
                        <Label htmlFor="pipeline-name">
                            Nombre del proceso
                        </Label>
                        <Input
                            id="pipeline-name"
                            name="name"
                            maxLength={120}
                            defaultValue={pipeline.name}
                        />
                        <InputError message={errors['name']} />
                    </div>
                    <ol aria-label="Etapas" className="grid gap-3">
                        {stages.map((stage, index) => (
                            <SettingsStageRow
                                key={index}
                                stage={stage}
                                index={index}
                                tools={{
                                    types: stageTypes,
                                    last: stages.length - 1,
                                    onChange: (change) =>
                                        setStages(
                                            changeStage(stages, index, change),
                                        ),
                                    onMove: (step) =>
                                        setStages(
                                            moveStage(stages, index, step),
                                        ),
                                    errors: {
                                        name: errors[`stages.${index}.name`],
                                        type: errors[`stages.${index}.type`],
                                    },
                                    onRemove: () =>
                                        setStages(removeStage(stages, index)),
                                }}
                            />
                        ))}
                    </ol>
                    <InputError message={errors['stages']} />
                    <div className="flex flex-wrap justify-between gap-3">
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => setStages(addStage(stages))}
                        >
                            <Plus />
                            Agregar etapa
                        </Button>
                        <Button type="submit" disabled={processing}>
                            {processing && <Spinner />}
                            Guardar proceso
                        </Button>
                    </div>
                </>
            )}
        </Form>
    );
}
