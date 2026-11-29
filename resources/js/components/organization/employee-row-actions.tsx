import { KeyRound, Pencil, UserCheck, UserMinus } from 'lucide-react';
import { useState } from 'react';
import ConfirmDialog from '@/components/humetria/confirm-dialog';
import RowMenu from '@/components/humetria/row-menu';
import DeactivateEmployeeDialog from '@/components/organization/deactivate-employee-dialog';
import EmployeeSheet from '@/components/organization/employee-sheet';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { reactivate, update } from '@/routes/tenant/employees';
import { index as access } from '@/routes/tenant/worker-access';
import type { EmployeeChoices, EmployeeRow } from '@/types';

type Action = 'edit' | 'deactivate' | 'reactivate';

/**
 * An active employee is edited, their access opened in «Accesos» (invite, reissue, their keys) or deactivated (apart, in the
 * destructive color); a deactivated one is reactivated.
 */
export default function EmployeeRowActions({
    employee,
    choices,
}: {
    employee: EmployeeRow;
    choices: EmployeeChoices;
}) {
    const tenantSlug = useTenantSlug();
    const [open, setOpen] = useState<Action | null>(null);
    const dialog = (action: Action) => ({
        open: open === action,
        onOpenChange: (isOpen: boolean) => setOpen(isOpen ? action : null),
    });
    const ids = { tenant: tenantSlug, employee: employee.id };

    return (
        <>
            <RowMenu
                label={`Acciones de ${employee.name}`}
                test="employee-actions"
                items={
                    employee.deactivated_on === null
                        ? [
                              {
                                  label: 'Editar',
                                  icon: Pencil,
                                  onSelect: () => setOpen('edit'),
                              },
                              {
                                  label: 'Ver su acceso',
                                  icon: KeyRound,
                                  href: access.url(tenantSlug, {
                                      query: { q: employee.name },
                                  }),
                              },
                              {
                                  label: 'Dar de baja',
                                  icon: UserMinus,
                                  onSelect: () => setOpen('deactivate'),
                                  destructive: true,
                              },
                          ]
                        : [
                              {
                                  label: 'Reactivar',
                                  icon: UserCheck,
                                  onSelect: () => setOpen('reactivate'),
                              },
                          ]
                }
            />
            <EmployeeSheet
                {...dialog('edit')}
                copy={{
                    title: 'Editar empleado',
                    description: `Corrige los datos de ${employee.name}.`,
                    submit: 'Guardar',
                }}
                form={update.form(ids)}
                choices={choices}
                employee={employee}
            />
            <ConfirmDialog
                {...dialog('reactivate')}
                title={`¿Reactivar a ${employee.name}?`}
                description="Vuelve a contar en su centro de trabajo y a recibir encuestas. Su historia se conserva."
                confirmLabel="Sí, reactivar"
                dismissLabel="Volver"
                destructive={false}
                form={reactivate.form(ids)}
                preserveScroll
            />
            <DeactivateEmployeeDialog
                {...dialog('deactivate')}
                employee={employee}
            />
        </>
    );
}
