import Combobox from '@/components/humetria/combobox';
import FormSheet from '@/components/humetria/form-sheet';
import InputError from '@/components/humetria/input-error';
import { Label } from '@/components/ui/label';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { serverSource } from '@/lib/server-options';
import { update } from '@/routes/tenant/expenses/approvers';
import { options } from '@/routes/tenant/expenses/people';
import type { ExpenseApproverRow } from '@/types';

/**
 * Who approves first the expenses of one person, searched among the active people of the company. Only when the org chart
 * does not say it; the next levels still follow the person's chain.
 */
export default function ApproverSheet({
    open,
    onOpenChange,
    row,
}: {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    /** The exception being changed; null for a new one. */
    row: ExpenseApproverRow | null;
}) {
    const tenantSlug = useTenantSlug();
    const people = options.url(tenantSlug);

    return (
        <FormSheet
            open={open}
            onOpenChange={onOpenChange}
            title={
                row === null
                    ? 'Nuevo aprobador por persona'
                    : 'Cambiar el aprobador'
            }
            description="Reemplaza solo al primer jefe. Los niveles siguientes siguen el organigrama de la persona."
            form={update.form(tenantSlug)}
            submit="Guardar"
        >
            {(errors) => (
                <div className="grid gap-5">
                    {row === null ? (
                        <div className="grid gap-2">
                            <Label htmlFor="approver-employee">Persona</Label>
                            <Combobox
                                id="approver-employee"
                                name="employee_id"
                                source={serverSource(people)}
                                placeholder="Busca a la persona"
                                invalid={errors['employee_id'] !== undefined}
                            />
                            <InputError message={errors['employee_id']} />
                        </div>
                    ) : (
                        <div className="grid gap-1">
                            <input
                                type="hidden"
                                name="employee_id"
                                value={row.employeeId}
                            />
                            <span className="text-sm font-medium">Persona</span>
                            <p className="text-base">{row.employee}</p>
                        </div>
                    )}
                    <div className="grid gap-2">
                        <Label htmlFor="approver-approver">
                            Aprueba sus gastos
                        </Label>
                        <Combobox
                            id="approver-approver"
                            name="approver_id"
                            source={serverSource(people)}
                            defaultValue={
                                row === null
                                    ? undefined
                                    : {
                                          value: row.approverId,
                                          label: row.approver,
                                      }
                            }
                            placeholder="Busca a quien aprueba"
                            invalid={errors['approver_id'] !== undefined}
                        />
                        <InputError message={errors['approver_id']} />
                    </div>
                </div>
            )}
        </FormSheet>
    );
}
