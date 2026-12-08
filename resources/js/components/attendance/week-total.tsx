import { TriangleAlert } from 'lucide-react';
import WeekRibbon from '@/components/humetria/week-ribbon';
import type { WeekView } from '@/lib/attendance/week';
import { ribbonDays, weekNotices, weekTotal } from '@/lib/attendance/week-text';
import Notice from '@/components/humetria/notice';
import { cn } from '@/lib/utils';

/**
 * The week at a glance (board «Asistencia: su semana»): the total with its seven bars, ordinary and extra in a line each and
 * only the kinds of extra there are; under it, what the person should notice. Under 375 px the bars go below the total, so
 * «Total de la semana» keeps one line. `compact`, at the center's tablet: the total and its lines on one row, to leave the screen
 * to the days.
 */
export default function WeekTotal({
    week,
    compact = false,
}: {
    week: WeekView;
    compact?: boolean;
}) {
    const { total, lines, detail } = weekTotal(week);
    const notices = weekNotices(week);
    const all = detail === null ? lines : [...lines, detail];
    const rows = compact ? [all.join(' · ')] : all;

    return (
        <>
            <section
                aria-labelledby="week-total-title"
                className={cn(
                    'flex items-end justify-between gap-4 card p-6 max-[374px]:flex-col max-[374px]:items-start',
                    compact && 'items-center py-4',
                )}
            >
                <div
                    className={cn(
                        'flex min-w-0 flex-col',
                        compact && 'flex-row flex-wrap items-baseline gap-x-3',
                    )}
                >
                    <h2
                        id="week-total-title"
                        className={cn(
                            'text-base font-medium text-muted-foreground',
                            compact && 'basis-full',
                        )}
                    >
                        Total de la semana
                    </h2>
                    <p
                        className={cn(
                            'text-kpi whitespace-nowrap tabular-nums',
                            compact && 'text-title-portal',
                        )}
                    >
                        {total}
                    </p>
                    {rows.map((row) => (
                        <p
                            key={row}
                            className="text-base text-muted-foreground"
                        >
                            {row}
                        </p>
                    ))}
                </div>
                <WeekRibbon
                    days={ribbonDays(week.days)}
                    size={compact ? 'sm' : 'md'}
                />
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
