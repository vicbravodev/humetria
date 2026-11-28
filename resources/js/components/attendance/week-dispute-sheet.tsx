import BottomSheet from '@/components/humetria/bottom-sheet';
import DisputeForm from '@/components/attendance/dispute-form';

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
            title="No estoy de acuerdo"
            description="Diga qué no está bien; Recursos Humanos lo revisará."
            open={open}
            onOpenChange={(next) => {
                if (!next) {
                    onClose();
                }
            }}
        >
            <DisputeForm working={working} onSend={onSend} onCancel={onClose} />
        </BottomSheet>
    );
}
