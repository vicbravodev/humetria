import { Form } from '@inertiajs/react';
import { BriefcaseBusiness, FileText } from 'lucide-react';
import { useState } from 'react';
import RowMenu from '@/components/humetria/row-menu';
import type { RowMenuItem } from '@/components/humetria/row-menu';
import RequisitionJustificationDialog from '@/components/recruitment/requisition-justification-dialog';
import RequisitionRejectDialog from '@/components/recruitment/requisition-reject-dialog';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { shortDate } from '@/lib/calendar-date';
import { REQUISITION_STATUS } from '@/lib/recruitment/requisitions';
import { decide } from '@/routes/tenant/recruitment/requisitions';
import { edit } from '@/routes/tenant/recruitment/vacancies';
import type { RequisitionRow } from '@/types';

/**
 * The last cell of a requisition: «Rechazar» and «Aprobar» while it waits for whoever may answer it, or how it was answered;
 * the menu reads the justification and opens the vacancy it became.
 */
export default function RequisitionDecision({
    requisition,
    canDecide,
    canManage,
}: {
    requisition: RequisitionRow;
    canDecide: boolean;
    canManage: boolean;
}) {
    const tenantSlug = useTenantSlug();
    const [rejecting, setRejecting] = useState(false);
    const [reading, setReading] = useState(false);
    const route = { tenant: tenantSlug, requisition: requisition.id };
    const items: RowMenuItem[] = [
        {
            label: 'Ver justificación',
            icon: FileText,
            onSelect: () => setReading(true),
        },
        ...(canManage && requisition.vacancyId !== null
            ? [
                  {
                      label: 'Ver vacante',
                      icon: BriefcaseBusiness,
                      href: edit({
                          tenant: tenantSlug,
                          vacancy: requisition.vacancyId,
                      }),
                  },
              ]
            : []),
    ];
    const status = REQUISITION_STATUS[requisition.status];

    return (
        <div className="flex flex-wrap items-center justify-end gap-2">
            {requisition.status === 'pending' && canDecide ? (
                <>
                    <Button
                        variant="outline"
                        size="sm"
                        onClick={() => setRejecting(true)}
                    >
                        Rechazar
                    </Button>
                    <Form
                        {...decide.form(route)}
                        options={{ preserveScroll: true }}
                    >
                        {({ processing }) => (
                            <>
                                <input
                                    type="hidden"
                                    name="decision"
                                    value="approve"
                                />
                                <Button
                                    type="submit"
                                    size="sm"
                                    disabled={processing}
                                >
                                    Aprobar
                                </Button>
                            </>
                        )}
                    </Form>
                    <RequisitionRejectDialog
                        requisition={requisition}
                        open={rejecting}
                        onOpenChange={setRejecting}
                    />
                </>
            ) : (
                <span className="flex flex-col items-end gap-1">
                    <Badge variant={status.variant}>{status.label}</Badge>
                    {requisition.decidedOn !== null && (
                        <span className="text-meta text-muted-foreground tabular-nums">
                            {shortDate(requisition.decidedOn)}
                        </span>
                    )}
                </span>
            )}
            <RowMenu
                label={`Acciones de la requisición ${requisition.title}`}
                items={items}
            />
            <RequisitionJustificationDialog
                requisition={requisition}
                open={reading}
                onOpenChange={setReading}
            />
        </div>
    );
}
