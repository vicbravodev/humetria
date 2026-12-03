import ReportConfirmed from '@/components/attendance/report-confirmed';
import ReportFigure from '@/components/attendance/report-figure';
import { awayDays, hoursHint } from '@/lib/attendance/report-findings';
import { duration } from '@/lib/attendance/week-text';
import { plural } from '@/lib/plural';
import type { ReportSummary as Summary } from '@/types';

/**
 * The period at a glance (board A7), over every person-day of it: who, the hours and how much was confirmed, three figures
 * as the design system asks; the days with marks are counted in a line below them, and apart the days of vacations and
 * of leave (criterio 6.1).
 */
export default function ReportSummary({ summary }: { summary: Summary }) {
    const count = (value: number) => value.toLocaleString('es-MX');

    return (
        <section
            aria-label="El periodo en cifras"
            className="flex flex-col gap-3"
        >
            <div className="grid gap-3 sm:grid-cols-3">
                <ReportFigure
                    label="Personas"
                    value={count(summary.people)}
                    hint="Con al menos un día en el periodo"
                />
                <ReportFigure
                    label="Horas trabajadas"
                    value={duration(summary.workedMinutes)}
                    hint={hoursHint(
                        summary.ordinaryMinutes,
                        summary.overtimeMinutes,
                        summary.workedMinutes -
                            summary.ordinaryMinutes -
                            summary.overtimeMinutes,
                    )}
                />
                <ReportConfirmed
                    percent={summary.confirmedPercent}
                    confirmed={summary.confirmedDays}
                    days={summary.days}
                />
            </div>
            <p className="text-sm text-muted-foreground">
                {count(summary.days)}{' '}
                {plural(summary.days, 'día con marcas', 'días con marcas')},
                persona por persona.
                {awayDays(summary)}
            </p>
        </section>
    );
}
