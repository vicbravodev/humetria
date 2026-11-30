import Combobox from '@/components/humetria/combobox';
import FormDialog from '@/components/humetria/form-dialog';
import InputError from '@/components/humetria/input-error';
import { Label } from '@/components/ui/label';
import type { Option } from '@/lib/option-search';
import { countOf } from '@/lib/plural';
import { reject } from '@/routes/tenant/recruitment/applications';

/**
 * Rejects the chosen applications with a reason of the company's catalog. The candidates are told after the company's
 * delay, and an application moved back meanwhile is told nothing.
 */
export default function PipelineRejectDialog({
    route,
    ids,
    reasons,
    onClose,
}: {
    route: { tenant: string; vacancy: string };
    /** The applications to reject; none keeps it closed. */
    ids: string[];
    reasons: Option[];
    onClose: () => void;
}) {
    return (
        <FormDialog
            open={ids.length > 0}
            onOpenChange={(open) => !open && onClose()}
            title={`Rechazar ${countOf(ids.length, 'postulación', 'postulaciones')}`}
            description="El motivo se queda en cada postulación y no lo ve el candidato. Le escribimos con el texto de rechazo de tus ajustes, pasado el tiempo de espera."
            form={reject.form(route)}
            submit="Rechazar"
            tone="destructive"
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
                    <Label htmlFor="reject-reason">Motivo</Label>
                    <Combobox
                        id="reject-reason"
                        name="reason_id"
                        source={{ options: reasons }}
                        placeholder="Elige el motivo"
                        invalid={errors['reason_id'] !== undefined}
                    />
                    <InputError
                        message={
                            errors['reason_id'] ?? errors['application_ids']
                        }
                    />
                </div>
            )}
        </FormDialog>
    );
}
