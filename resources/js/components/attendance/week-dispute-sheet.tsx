import DisputeForm from '@/components/attendance/dispute-form';
import BottomSheet from '@/components/humetria/bottom-sheet';

/** «No estoy de acuerdo» in the same sheet from the bottom as a correction (hallazgo 22): the reason, then send or cancel. */
export default function WeekDisputeSheet({
    open,
    working,
    onSend,
    onClose,
}: {
    open: boolean;
    working: boolean;
    onSend: (reason: string) => void;
    onClose: () => void;
}) {
    return (
        <BottomSheet
            open={open}
            onOpenChange={(open) => {
                if (!open) {
                    onClose();
                }
            }}
            title="No estoy de acuerdo"
            description="Diga qué no está bien; Recursos Humanos lo revisará."
        >
            <DisputeForm working={working} onSend={onSend} onCancel={onClose} />
        </BottomSheet>
    );
}
