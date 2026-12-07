import DayCorrectionForm from '@/components/attendance/day-correction-form';
import BottomSheet from '@/components/humetria/bottom-sheet';
import type { DayDraft } from '@/lib/attendance/correction';
import type { DayAsk } from '@/lib/attendance/day-ask';
import { sheetTitle } from '@/lib/attendance/request-days';

/**
 * «Corregir este día»: the whole day as a sheet from the bottom, asked and signed once; the page stays behind. Open while
 * `ask` says which day.
 */
export default function DayCorrectionSheet({
    ask,
    working,
    onSend,
    onClose,
}: {
    ask: DayAsk | null;
    working: boolean;
    onSend: (draft: DayDraft) => void;
    onClose: () => void;
}) {
    const recorded = (ask?.day.marks.length ?? 0) > 0;

    return (
        <BottomSheet
            title={ask === null ? '' : sheetTitle(ask.day.date)}
            description={
                recorded
                    ? 'Cambie solo lo que esté mal. Hora de 24 horas.'
                    : 'Hora de 24 horas.'
            }
            open={ask !== null}
            onOpenChange={(open) => {
                if (!open) {
                    onClose();
                }
            }}
        >
            {ask !== null && (
                <DayCorrectionForm
                    key={ask.day.date}
                    ask={ask}
                    working={working}
                    onSend={onSend}
                />
            )}
        </BottomSheet>
    );
}
