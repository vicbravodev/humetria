import FormDialog from '@/components/humetria/form-dialog';
import InputError from '@/components/humetria/input-error';
import VacancyRangeFields from '@/components/recruitment/vacancy-range-fields';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { SALARY_UNITS } from '@/lib/recruitment/vacancies';
import { decide } from '@/routes/tenant/recruitment/requisitions';
import type { RequisitionRow } from '@/types';

/** Approves a requisition that came without its whole range: RH gives the range, which stays fixed on its vacancy. */
export default function RequisitionApproveDialog({
    requisition,
    open,
    onOpenChange,
}: {
    requisition: RequisitionRow;
    open: boolean;
    onOpenChange: (open: boolean) => void;
}) {
    const tenantSlug = useTenantSlug();

    return (
        <FormDialog
            open={open}
            onOpenChange={onOpenChange}
            title={`Aprobar la requisición de ${requisition.title}`}
            description="Llegó sin rango salarial. Captúralo: la vacante se crea con él y no se cambia después."
            form={decide.form({
                tenant: tenantSlug,
                requisition: requisition.id,
            })}
            submit="Aprobar requisición"
        >
            {(errors) => (
                <div className="grid gap-2">
                    <input type="hidden" name="decision" value="approve" />
                    <VacancyRangeFields
                        range={{ min: '', max: '', unit: SALARY_UNITS[0] }}
                        locked={false}
                        errors={errors}
                    />
                    <InputError message={errors['requisition']} />
                </div>
            )}
        </FormDialog>
    );
}
