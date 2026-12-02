import WeekPanelBar from '@/components/attendance/week-panel-bar';
import { weekAnswerParts, weekHoursParts } from '@/lib/attendance/overview';
import { duration } from '@/lib/attendance/week-text';
import type { AttendanceOverviewProps } from '@/types';

/** «Cómo van las N semanas»: how the people answered it and the hours of the week split in ordinary and extra. */
export default function WeekPanel({
    counts,
    hours,
}: Pick<AttendanceOverviewProps, 'counts' | 'hours'>) {
    const answers = weekAnswerParts(counts);
    const worked = weekHoursParts(hours);
    const total = worked.reduce((sum, part) => sum + part.value, 0);
    const read = (parts: { shown: string; name: string }[]) =>
        parts.map((part) => `${part.shown} ${part.name.toLowerCase()}`);

    return (
        <aside
            aria-labelledby="semanas"
            className="flex min-w-0 flex-col gap-5 card p-6"
        >
            <h2 id="semanas" className="text-card-title">
                {counts.all === 1
                    ? 'Cómo va la semana de 1 persona'
                    : `Cómo van las ${counts.all} semanas`}
            </h2>
            <WeekPanelBar label={read(answers).join(', ')} parts={answers} />
            <hr />
            <div className="flex flex-col gap-2.5">
                <span className="text-caption text-muted-foreground">
                    Horas de la semana
                </span>
                <p className="flex items-baseline gap-2.5">
                    <span className="text-kpi tabular-nums">
                        {duration(total)}
                    </span>
                    <span className="text-sm text-muted-foreground">
                        trabajadas
                    </span>
                </p>
                <WeekPanelBar
                    inline
                    label={read(worked).join(', ')}
                    parts={worked}
                />
            </div>
        </aside>
    );
}
