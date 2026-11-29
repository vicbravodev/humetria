import { Form } from '@inertiajs/react';
import { useState } from 'react';
import InputError from '@/components/humetria/input-error';
import RequisitionApproveDialog from '@/components/recruitment/requisition-approve-dialog';
import { Button } from '@/components/ui/button';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { decide } from '@/routes/tenant/recruitment/requisitions';
import type { RequisitionRow } from '@/types';

/** «Aprobar»: in one click when the requisition has its range; otherwise it asks RH for the range first. */
export default function RequisitionApprove({
    requisition,
}: {
    requisition: RequisitionRow;
}) {
    const tenantSlug = useTenantSlug();
    const [asking, setAsking] = useState(false);
    const { min, max, unit } = requisition.salary;

    if (min === null || max === null || unit === null) {
        return (
            <>
                <Button size="sm" onClick={() => setAsking(true)}>
                    Aprobar
                </Button>
                <RequisitionApproveDialog
                    requisition={requisition}
                    open={asking}
                    onOpenChange={setAsking}
                />
            </>
        );
    }

    return (
        <Form
            {...decide.form({
                tenant: tenantSlug,
                requisition: requisition.id,
            })}
            options={{ preserveScroll: true }}
        >
            {({ processing, errors }) => (
                <>
                    <input type="hidden" name="decision" value="approve" />
                    <Button type="submit" size="sm" disabled={processing}>
                        Aprobar
                    </Button>
                    <InputError message={errors['requisition']} />
                </>
            )}
        </Form>
    );
}
