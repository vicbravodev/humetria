import BottomSheet from '@/components/humetria/bottom-sheet';
import PunchOfflineForm from '@/components/attendance/punch-offline-form';
import { markName } from '@/lib/attendance/next-step';
import type { MarkType } from '@/lib/attendance/next-step';

/**
 * A mark without a connection and without a QR, as a sheet from the bottom: the hour and the note, then the person's
 * fingerprint, face or PIN. With a QR read there is no sheet: the hour is the phone's at the tap and the code only sets a
 * «not before». Open while `type` says which mark.
 */
export default function PunchOfflineSheet({
    type,
    busy,
    note = null,
    onSave,
    onClose,
}: {
    type: MarkType | null;
    busy: boolean;
    /** What the note starts with: the reason of a return already written. */
    note?: string | null;
    onSave: (draft: { time: string; note: string }) => void;
    onClose: () => void;
}) {
    return (
        <BottomSheet
            title={
                type === null
                    ? 'Marcar sin internet'
                    : `${markName(type)} sin internet`
            }
            description="No hay internet: su marca se guarda en este teléfono y se envía sola."
            open={type !== null}
            onOpenChange={(open) => {
                if (!open) {
                    onClose();
                }
            }}
        >
            {type !== null && (
                <PunchOfflineForm busy={busy} note={note} onSave={onSave} />
            )}
        </BottomSheet>
    );
}
