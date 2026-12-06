import FormDialog from '@/components/humetria/form-dialog';
import InputError from '@/components/humetria/input-error';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import type { LooseningChange } from '@/hooks/use-center-rules-save';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { rules as saveRules } from '@/routes/tenant/attendance/centers';

/**
 * Loosening a rule of a center asks why (criterio 4.2): the reason goes to the audit trail with the before and after, and
 * never to a log. The dialog sends the center's rules with the one changed.
 */
export default function CenterRulesReasonDialog({
    centerId,
    change,
    onOpenChange,
}: {
    centerId: string;
    change: LooseningChange | null;
    onOpenChange: (open: boolean) => void;
}) {
    const tenantSlug = useTenantSlug();

    return (
        <FormDialog
            open={change !== null}
            onOpenChange={onOpenChange}
            title="¿Por qué afloja esta regla?"
            description={
                change === null
                    ? ''
                    : `${change.title}: «${change.value}». ${change.effect} El motivo queda en la bitácora con el antes y el después.`
            }
            form={saveRules.form({ tenant: tenantSlug, workCenter: centerId })}
            submit="Aflojar la regla"
        >
            {(errors) => (
                <div className="flex flex-col gap-2">
                    {Object.entries(change?.sent ?? {}).map(([key, value]) => (
                        <input
                            key={key}
                            type="hidden"
                            name={key}
                            value={value}
                        />
                    ))}
                    <Label htmlFor="center-rules-reason">Motivo</Label>
                    <Textarea
                        id="center-rules-reason"
                        name="reason"
                        required
                        maxLength={500}
                        rows={3}
                        aria-invalid={errors['reason'] !== undefined}
                        placeholder="Ej. lo acordamos con el sindicato de este centro."
                    />
                    <InputError
                        message={
                            errors['reason'] ??
                            errors['require_qr_onsite'] ??
                            errors['require_qr_breaks'] ??
                            errors['out_of_zone'] ??
                            errors['late_tolerance_minutes'] ??
                            errors['overtime_requires_authorization'] ??
                            errors['internal_overtime_cap_hours'] ??
                            errors['rules']
                        }
                    />
                </div>
            )}
        </FormDialog>
    );
}
