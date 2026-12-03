import { TriangleAlert } from 'lucide-react';
import WeekRibbon from '@/components/humetria/week-ribbon';
import type { WeekView } from '@/lib/attendance/week';
import { ribbonDays, weekNotices, weekTotal } from '@/lib/attendance/week-text';
import Notice from '@/components/humetria/notice';

/**
 * The week at a glance (board «Asistencia: su semana»): the total with its seven bars, ordinary and extra in a line each and
 * only the kinds of extra there are; under it, what the person should notice. Under 375 px the bars go below the total, so
 * «Total de la semana» keeps one line.
 */
export default function WeekTotal({ week }: { week: WeekView }) {
    const { total, lines, detail } = weekTotal(week);
    const notices = weekNotices(week);

    return (
        <>
            <section
                aria-labelledby="week-total-title"
                className="flex items-end justify-between gap-4 card p-6 max-[374px]:flex-col max-[374px]:items-start"
            >
                <div className="flex min-w-0 flex-col">
                    <h2
                        id="week-total-title"
                        className="text-base font-medium text-muted-foreground"
                    >
                        Total de la semana
                    </h2>
                    <p className="text-kpi tabular-nums">{total}</p>
                    {lines.map((line) => (
                        <p
                            key={line}
                            className="text-base text-muted-foreground"
                        >
                            {line}
                        </p>
                    ))}
                    {detail !== null && (
                        <p className="text-base text-muted-foreground">
                            {detail}
                        </p>
                    )}
                </div>
                <WeekRibbon days={ribbonDays(week.days)} size="md" />
            </section>
            {notices.length > 0 && (
                <Notice size="portal" icon={TriangleAlert}>
                    <ul className="flex flex-col gap-2">
                        {notices.map((notice) => (
                            <li key={notice}>{notice}</li>
                        ))}
                    </ul>
                </Notice>
            )}
        </>
    );
}
