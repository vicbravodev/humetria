import { useState } from 'react';
import OverviewKpis from '@/components/attendance/overview-kpis';
import OverviewToday from '@/components/attendance/overview-today';
import SegmentedControl from '@/components/humetria/segmented-control';
import type { AttendanceOverviewProps } from '@/types';

type Period = 'today' | 'week';

const PERIODS: { value: Period; label: string }[] = [
    { value: 'today', label: 'Hoy' },
    { value: 'week', label: 'La semana' },
];

/**
 * The three figures of the overview (board Resumen), of today or of the week shown: today first while the week is still
 * going, the week once it ended. Today is today whatever week the list shows.
 */
export default function OverviewPeriod(props: AttendanceOverviewProps) {
    const [period, setPeriod] = useState<Period>(
        props.week.over ? 'week' : 'today',
    );

    return (
        <section
            aria-label="Cifras de asistencia"
            className="@container flex flex-col gap-4"
        >
            <div className="w-full sm:max-w-sm">
                <SegmentedControl
                    label="Qué periodo ver"
                    options={PERIODS}
                    value={period}
                    onChange={setPeriod}
                />
            </div>
            {period === 'today' ? (
                <OverviewToday
                    today={props.today}
                    visiting={props.visitingToday}
                />
            ) : (
                <OverviewKpis {...props} />
            )}
        </section>
    );
}
