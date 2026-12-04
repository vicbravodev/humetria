import DayTrack from '@/components/attendance/day-track';
import DayTrackAxis from '@/components/attendance/day-track-axis';
import TrackLegend from '@/components/attendance/track-legend';
import { compareTitle } from '@/lib/attendance/correction-blocks';
import { correctionTrack } from '@/lib/attendance/correction-track';
import { legendItems } from '@/lib/attendance/report-week';
import type { CorrectionDetail } from '@/types';

const ROW =
    'grid gap-x-4 gap-y-1 @lg:grid-cols-[8rem_minmax(0,1fr)] @lg:items-center';

/**
 * The day of the request as it is and as it would be if approved, on the same axis of hours so the difference is seen by
 * eye: the requested mark is the dashed ring and the stretch it would add, the dashed outline. A changed hour leaves the
 * original out of the second row. Its guide, folded, under it.
 */
export default function DayCompare({
    day,
    previousAt,
}: {
    day: NonNullable<CorrectionDetail['day']>;
    previousAt: string | null;
}) {
    const { before, after, window } = correctionTrack(day, previousAt);
    const rows = [
        {
            title: 'Hoy en el registro',
            note: 'Lo que cuenta ahora',
            day: before,
        },
        { title: 'Si la apruebas', note: 'Lo que pasaría', day: after },
    ];

    return (
        <section className="flex flex-col gap-3">
            <h3 className="text-card-title">{compareTitle(day.date)}</h3>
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
                        <DayTrack
                            day={row.day}
                            window={window}
                            size="md"
                            label={row.title}
                        />
                    </div>
                ))}
            </div>
            <TrackLegend items={legendItems([before, after])} />
        </section>
    );
}
