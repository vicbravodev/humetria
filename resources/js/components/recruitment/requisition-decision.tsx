import { BriefcaseBusiness, FileText, MessageSquareText } from 'lucide-react';
import { useState } from 'react';
import RowMenu from '@/components/humetria/row-menu';
import type { RowMenuItem } from '@/components/humetria/row-menu';
import RequisitionApprove from '@/components/recruitment/requisition-approve';
import RequisitionChangeDialog from '@/components/recruitment/requisition-change-dialog';
import RequisitionJustificationDialog from '@/components/recruitment/requisition-justification-dialog';
import RequisitionRejectDialog from '@/components/recruitment/requisition-reject-dialog';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { shortDate } from '@/lib/calendar-date';
import { REQUISITION_STATUS } from '@/lib/recruitment/requisitions';
import { edit } from '@/routes/tenant/recruitment/vacancies';
import type { RequisitionRow } from '@/types';

/**
 * The last cell of a requisition: «Rechazar» and «Aprobar» while it waits for whoever may answer it, or how it was answered;
 * the menu reads the justification, sends a waiting one back to its manager with what to change, and opens the vacancy it
 * became.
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
    const [changing, setChanging] = useState(false);
    const asksChange = requisition.status === 'pending' && canDecide;
    const items: RowMenuItem[] = [
        {
            label: 'Ver justificación',
            icon: FileText,
            onSelect: () => setReading(true),
        },
        ...(asksChange
            ? [
                  {
                      label: 'Pedir un cambio al jefe',
                      icon: MessageSquareText,
                      onSelect: () => setChanging(true),
                  },
              ]
            : []),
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
        <div className="flex flex-wrap items-center justify-end gap-2 md:flex-nowrap md:whitespace-nowrap">
            {requisition.status === 'pending' && canDecide ? (
                <>
                    <Button
                        variant="outline"
                        size="sm"
                        onClick={() => setRejecting(true)}
                    >
                        Rechazar
                    </Button>
                    <RequisitionApprove requisition={requisition} />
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
            {asksChange && (
                <RequisitionChangeDialog
                    requisition={requisition}
                    open={changing}
                    onOpenChange={setChanging}
                />
            )}
            <RequisitionJustificationDialog
                requisition={requisition}
                open={reading}
                onOpenChange={setReading}
            />
        </div>
    );
}
