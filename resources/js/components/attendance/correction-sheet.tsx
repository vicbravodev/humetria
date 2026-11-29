import BottomSheet from '@/components/humetria/bottom-sheet';
import CorrectionForm from '@/components/attendance/correction-form';
import { correctionDay } from '@/lib/attendance/correction';
import type {
    CorrectionAsk,
    CorrectionDraft,
} from '@/lib/attendance/correction';

/**
 * A correction asked as a sheet from the bottom, one mark at a time (board «Asistencia: pedir una corrección»): what is
 * asked and its day at the top, the form under it; the page stays behind. Open while `ask` says what to ask.
 */
export default function CorrectionSheet({
    ask,
    working,
    onSend,
    onClose,
}: {
    ask: CorrectionAsk | null;
    working: boolean;
    onSend: (draft: CorrectionDraft) => void;
    onClose: () => void;
}) {
    return (
        <BottomSheet
            title={ask?.title ?? ''}
            description={ask === null ? '' : correctionDay(ask.date)}
            open={ask !== null}
            onOpenChange={(open) => {
                if (!open) {
                    onClose();
                }
            }}
        >
            {ask !== null && (
                <CorrectionForm
                    key={`${ask.date}-${ask.markId ?? 'missing'}`}
                    ask={ask}
                    working={working}
                    onSend={onSend}
                    onCancel={onClose}
                />
            )}
        </BottomSheet>
    );
}
