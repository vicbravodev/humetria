import Combobox from '@/components/humetria/combobox';
import FormDialog from '@/components/humetria/form-dialog';
import InputError from '@/components/humetria/input-error';
import { Label } from '@/components/ui/label';
import { countOf } from '@/lib/plural';
import { move } from '@/routes/tenant/recruitment/applications';
import type { PipelineLane } from '@/types';

/** Moves the chosen applications to one stage; never to the offer nor the hire, which come by their own steps. */
export default function PipelineMoveDialog({
    route,
    ids,
    stages,
    onClose,
}: {
    route: { tenant: string; vacancy: string };
    /** The applications to move; none keeps it closed. */
    ids: string[];
    stages: PipelineLane[];
    onClose: () => void;
}) {
    return (
        <FormDialog
            open={ids.length > 0}
            onOpenChange={(open) => !open && onClose()}
            title={`Mover ${countOf(ids.length, 'postulación', 'postulaciones')}`}
            description="Cada una pasa a la etapa que elijas y su historial guarda quién la movió. Si la etapa avisa al candidato, le llega un correo."
            form={move.form(route)}
            submit="Mover"
        >
            {(errors) => (
                <div className="grid gap-2">
                    {ids.map((id) => (
                        <input
                            key={id}
                            type="hidden"
                            name="application_ids[]"
                            value={id}
                        />
                    ))}
                    <Label htmlFor="move-stage">Etapa</Label>
                    <Combobox
                        id="move-stage"
                        name="stage_id"
                        source={{
                            options: stages.map((stage) => ({
                                value: stage.id,
                                label: stage.name,
                            })),
                        }}
                        placeholder="Elige la etapa"
                        invalid={errors['stage_id'] !== undefined}
                    />
                    <InputError
                        message={
                            errors['stage_id'] ?? errors['application_ids']
                        }
                    />
                </div>
            )}
        </FormDialog>
    );
}
