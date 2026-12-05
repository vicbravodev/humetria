import DayTrack from '@/components/attendance/day-track';
import DayTrackAxis from '@/components/attendance/day-track-axis';
import TrackLegend from '@/components/attendance/track-legend';
import { compareTitle } from '@/lib/attendance/correction-blocks';
import type { Verdict } from '@/lib/attendance/correction-day';
import { correctionTrack } from '@/lib/attendance/correction-track';
import { legendItems } from '@/lib/attendance/report-week';
import type { CorrectionDetail } from '@/types';

const ROW =
    'grid gap-x-4 gap-y-1 @lg:grid-cols-[8rem_minmax(0,1fr)] @lg:items-center';

/**
 * The day in the record and as what is chosen would leave it, on the same axis of hours so the difference is seen by eye:
 * a mark moved is the diamond, one added the dashed ring. A day that would not stay in order is not drawn.
 */
export default function DayCompare({
    detail,
    verdict,
}: {
    detail: CorrectionDetail;
    verdict: Verdict;
}) {
    const { before, after, window } = correctionTrack(detail, verdict);
    const rows = [
        { title: 'En el registro', note: 'Lo que cuenta ahora', day: before },
        { title: 'Cómo queda', note: 'Con lo que elegiste', day: after },
    ];

    return (
        <section className="flex flex-col gap-3">
            <h3 className="text-card-title">{compareTitle(detail.day)}</h3>
            <div className="flex flex-col gap-3">
                <div className={ROW}>
                    <span className="hidden @lg:block" />
                    <DayTrackAxis window={window} />
                </div>
                {rows.map((row) => (
                    <div key={row.title} className={ROW}>
                        <span className="flex flex-col">
                            <strong className="font-semibold">
                                {row.title}
                            </strong>
                            <span className="text-caption text-muted-foreground">
                                {row.note}
                            </span>
                        </span>
                        {row.day === null ? (
                            <p className="rounded-lg bg-muted px-3.5 py-3 text-sm text-muted-foreground">
                                Así el día no queda en orden.
                            </p>
                        ) : (
                            <DayTrack
                                day={row.day}
                                window={window}
                                size="md"
                                label={row.title}
                            />
                        )}
                    </div>
                ))}
            </div>
            <TrackLegend
                items={legendItems(after === null ? [before] : [before, after])}
            />
        </section>
    );
}
