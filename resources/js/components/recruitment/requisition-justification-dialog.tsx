import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogTitle,
} from '@/components/ui/dialog';
import { reasonText } from '@/lib/recruitment/requisitions';
import type { RequisitionRow } from '@/types';

/** Why the manager asked for the opening, in their words, and the reason RH gave when it rejected it. */
export default function RequisitionJustificationDialog({
    requisition,
    open,
    onOpenChange,
}: {
    requisition: RequisitionRow;
    open: boolean;
    onOpenChange: (open: boolean) => void;
}) {
    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="sm:max-w-lg">
                <DialogTitle>{requisition.title}</DialogTitle>
                <DialogDescription>
                    {reasonText(requisition)}. La pidió {requisition.requester}.
                </DialogDescription>
                <p className="text-sm whitespace-pre-line">
                    {requisition.justification}
                </p>
                {requisition.note !== null && (
                    <p className="text-sm text-muted-foreground">
                        Motivo del rechazo: {requisition.note}
                    </p>
                )}
                <DialogFooter>
                    <DialogClose asChild>
                        <Button variant="outline">Cerrar</Button>
                    </DialogClose>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
