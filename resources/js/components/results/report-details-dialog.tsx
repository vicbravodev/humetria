import { useState } from 'react';
import FormSheet from '@/components/humetria/form-sheet';
import ReportFields from '@/components/results/report-details-fields';
import { Button } from '@/components/ui/button';
import { SheetTrigger } from '@/components/ui/sheet';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { update } from '@/routes/tenant/campaigns/report';
import type { ReportForm } from '@/types';

/** Where HR writes the parts of the report the platform cannot: objective, activities, conclusions and the rest. */
export default function ReportDetailsDialog({
    campaignId,
    form,
    complete,
}: {
    campaignId: string;
    form: ReportForm;
    /** Whether HR already filled it in: then it is edited, not completed. */
    complete: boolean;
}) {
    const tenantSlug = useTenantSlug();
    const [open, setOpen] = useState(false);

    return (
        <FormSheet
            open={open}
            onOpenChange={setOpen}
            trigger={
                <SheetTrigger asChild>
                    <Button variant="outline">
                        {complete ? 'Editar informe' : 'Completar informe'}
                    </Button>
                </SheetTrigger>
            }
            title="Completar el informe"
            description="Lo que pide el numeral 7.7 y la plataforma no puede saber. Los datos del centro, el método y los resultados se llenan solos."
            form={update.form([tenantSlug, campaignId])}
            submit="Guardar"
        >
            {(errors, clearErrors) => (
                <ReportFields
                    form={form}
                    errors={errors}
                    clearErrors={clearErrors}
                />
            )}
        </FormSheet>
    );
}
