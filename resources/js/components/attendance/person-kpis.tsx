import InternalCapBadge from '@/components/attendance/internal-cap-badge';
import KpiCard from '@/components/humetria/kpi-card';
import TrendLine from '@/components/humetria/trend-line';
import WeekRibbon from '@/components/humetria/week-ribbon';
import { weekToResolve } from '@/lib/attendance/person-summary';
import { dayHours } from '@/lib/attendance/report';
import { ribbonTips } from '@/lib/attendance/week-ribbon';
import { duration, ribbonDays } from '@/lib/attendance/week-text';
import type { AttendancePersonProps } from '@/types';

/**
 * The week in three figures (board Persona): the hours worked against those agreed, with the ribbon of its days; the
 * overtime, with its trend over the last weeks and the internal cap it went past; and what is left to resolve, said by name.
 */
export default function PersonKpis({
    week,
    weeks,
}: Pick<AttendancePersonProps, 'week' | 'weeks'>) {
    const { summary, days } = week;
    const worked =
        summary.ordinaryMinutes +
        summary.overtimeMinutes +
        summary.restDayMinutes;
    const agreed = days.reduce((total, day) => total + day.scheduledMinutes, 0);
    const extra = summary.doubleMinutes + summary.tripleMinutes;
    const resolve = weekToResolve(days, week.requests);
    const ribbon = ribbonDays(days);
    // The week in view is one of the last ones: the internal cap of its line (criterio 2.3).
    const cap =
        weeks.find((line) => line.start === week.start)?.overInternalCap ??
        null;

    return (
        <div className="@container">
            <div className="grid grid-cols-1 gap-4 @xl:grid-cols-3">
                <KpiCard
                    label="Trabajadas"
                    value={<span className="ph-mask">{duration(worked)}</span>}
                    note={
                        <span className="ph-mask">{`de ${duration(agreed)} pactadas`}</span>
                    }
                >
                    <WeekRibbon
                        days={ribbon}
                        labeled
                        tips={ribbonTips(ribbon)}
                    />
                </KpiCard>
                <KpiCard
                    label="Extra"
                    value={<span className="ph-mask">{duration(extra)}</span>}
                    note={
                        <span className="ph-mask">
                            {extra === 0
                                ? 'Sin tiempo extra'
                                : dayHours({
                                      ...summary,
                                      ordinaryMinutes: 0,
                                      restDayMinutes: 0,
                                  })}
                        </span>
                    }
                >
                    <TrendLine
                        values={weeks
                            .map((line) => line.overtimeMinutes)
                            .reverse()}
                    />
                    <span className="text-caption text-muted-foreground">
                        {weeks.length === 1
                            ? 'Minutos extra de su única semana.'
                            : `Minutos extra de las últimas ${weeks.length} semanas.`}
                    </span>
                    <div>
                        <InternalCapBadge hours={cap} />
                    </div>
                </KpiCard>
                <KpiCard
                    label="Por resolver"
                    value={<span className="ph-mask">{resolve.count}</span>}
                    note={<span className="ph-mask">{resolve.note}</span>}
                />
            </div>
        </div>
    );
}
