import DayCorrectionSheet from '@/components/attendance/day-correction-sheet';
import PunchFeedback from '@/components/attendance/punch-feedback';
import { usePunchCorrection } from '@/hooks/use-punch-correction';
import { refusedAsk } from '@/lib/attendance/day-ask';

/**
 * When a mark was refused: the person asks RH to add it in the sheet of its day, with the hour of the center's clock already
 * there (read when they open it: the time of the mark refused), and is told it arrived. Open while `asking` has the date and time.
 */
export default function PunchCorrection({
    optionsUrl,
    url,
    asking,
    onClose,
    onSent,
}: {
    optionsUrl: string;
    url: string;
    asking: { date: string; time: string } | null;
    onClose: () => void;
    /** The request reached RH (before the sheet closes): what the caller does once it was asked. */
    onSent?: () => void;
}) {
    const { working, feedback, ask } = usePunchCorrection({ optionsUrl, url });

    return (
        <>
            <DayCorrectionSheet
                ask={asking === null ? null : refusedAsk(asking)}
                working={working}
                onSend={(draft) =>
                    void ask(draft).then((sent) => {
                        if (sent) {
                            onSent?.();
                            onClose();
                        }
                    })
                }
                onClose={onClose}
            />
            <PunchFeedback feedback={feedback} />
        </>
    );
}
