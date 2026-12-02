import DayTrack from '@/components/attendance/day-track';
import DayTrackAxis from '@/components/attendance/day-track-axis';
import { correctionTrack } from '@/lib/attendance/correction-track';
import type { CorrectionDetail } from '@/types';

/**
 * «Ese día en el registro»: the day as it is and as it would be if the request is approved, on the same axis of hours so the
 * difference is seen by eye (the requested mark is the dashed ring).
 */
export default function DayCompare({
    day,
}: {
    day: NonNullable<CorrectionDetail['day']>;
}) {
    const { before, after, window } = correctionTrack(day);

    return (
        <div className="flex flex-col gap-2">
            <DayTrackAxis window={window} />
            <p className="text-sm font-medium text-muted-foreground">Hoy</p>
            <DayTrack day={before} window={window} label="El día hoy" />
            <p className="text-sm font-medium text-muted-foreground">
                Si apruebas
            </p>
            <DayTrack day={after} window={window} label="El día si apruebas" />
        </div>
    );
}
