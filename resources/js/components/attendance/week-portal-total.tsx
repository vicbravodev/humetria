import { TriangleAlert } from 'lucide-react';
import { Fragment } from 'react';
import Notice from '@/components/humetria/notice';
import WeekRibbon from '@/components/humetria/week-ribbon';
import type { WeekView } from '@/lib/attendance/week';
import { totalBreakdown } from '@/lib/attendance/week-portal';
import { ribbonDays, weekNotices, weekTotal } from '@/lib/attendance/week-text';

/**
 * The total of «Mi semana» (board 5): the figure alone on its line, no card; under it ordinary, extra and each kind of extra,
 * the seven bars beside (they tell a day away), and what the person should notice. The tablet keeps its own (`WeekTotal`).
 */
export default function WeekPortalTotal({ week }: { week: WeekView }) {
    const { total } = weekTotal(week);
    const notices = weekNotices(week);

    return (
        <>
            <section
                aria-labelledby="week-total-title"
                className="flex items-end justify-between gap-4"
            >
                <div className="flex min-w-0 flex-col">
                    <h2 id="week-total-title" className="sr-only">
                        Total de la semana
                    </h2>
                    <p className="text-kpi whitespace-nowrap tabular-nums">
                        {total}
                    </p>
                    <p className="text-base text-muted-foreground">
                        {totalBreakdown(week)
                            .split(' · ')
                            .map((item, index) => (
                                <Fragment key={item}>
                                    {index > 0 && ' · '}
                                    <span className="whitespace-nowrap">
                                        {item}
                                    </span>
                                </Fragment>
                            ))}
                    </p>
                </div>
                <WeekRibbon days={ribbonDays(week.days)} size="sm" />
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
