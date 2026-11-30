import FormSheet from '@/components/humetria/form-sheet';
import HiringRequisitionFields from '@/components/recruitment/hiring-requisition-fields';
import { store, update } from '@/routes/portal/hiring/requisitions';
import type { HiringRequisitionForm } from '@/types';

const EMPTY: HiringRequisitionForm = {
    jobTitle: '',
    openingsCount: 1,
    reason: 'new',
    justification: '',
};

/**
 * «Pedir una plaza»: the job, how many, new or a replacement, and what for. With `requisition` it sends again the one RH
 * sent back, with what the boss wrote.
 */
export default function HiringRequisitionSheet({
    slug,
    requisition,
    open,
    onOpenChange,
}: {
    slug: string;
    requisition: { id: string; form: HiringRequisitionForm } | null;
    open: boolean;
    onOpenChange: (open: boolean) => void;
}) {
    return (
        <FormSheet
            open={open}
            onOpenChange={onOpenChange}
            title={
                requisition === null
                    ? 'Pedir una plaza'
                    : 'Cambiar y mandar de nuevo'
            }
            description="Recursos Humanos la revisa y le avisa por correo lo que decida."
            form={
                requisition === null
                    ? store.form(slug)
                    : update.form({ tenant: slug, requisition: requisition.id })
            }
            submit="Enviar a Recursos Humanos"
        >
            {(errors) => (
                <HiringRequisitionFields
                    before={requisition?.form ?? EMPTY}
                    errors={errors}
                />
            )}
        </FormSheet>
    );
}
