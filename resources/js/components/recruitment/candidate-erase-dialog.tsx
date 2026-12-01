import ConfirmDialog from '@/components/humetria/confirm-dialog';

/** «¿Pedir que borren sus datos?»: what an erasure means before the person asks for it. */
export default function CandidateEraseDialog({
    open,
    days,
    onOpenChange,
    onConfirm,
}: {
    open: boolean;
    days: number;
    onOpenChange: (open: boolean) => void;
    onConfirm: () => void;
}) {
    return (
        <ConfirmDialog
            open={open}
            onOpenChange={onOpenChange}
            onConfirm={onConfirm}
            title="¿Pedir que borren sus datos?"
            description={`La empresa le responde en ${days} días. Al hacerlo deja de tomarle en cuenta, sus postulaciones en proceso quedan retiradas y este enlace deja de abrir.`}
            confirmLabel="Pedir que los borren"
            dismissLabel="Volver"
        />
    );
}
