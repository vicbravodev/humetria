import type { WeekView } from '@/lib/attendance/week';
import { statusText, weekTotal } from '@/lib/attendance/week-text';

/**
 * What «Mi semana» says under its title (board 5): why it cannot be confirmed yet, or when it was disputed or still goes on;
 * nothing for a week that only waits to be read, nor for a confirmed one (its moment goes under the days). The tablet keeps
 * `statusText` whole.
 */
export function headingDetail(
    view: Pick<WeekView, 'status' | 'answeredAt' | 'blocked'>,
): string | null {
    if (
        view.status === 'confirmed' ||
        (view.status === 'pending' && view.blocked === null)
    ) {
        return null;
    }

    return statusText(view).detail;
}

/** The line under the total of «Mi semana»: ordinary, extra and each kind of extra there is, on one line. */
export function totalBreakdown(
    view: Pick<WeekView, 'days' | 'summary'>,
): string {
    const { lines, detail } = weekTotal(view);

    return (detail === null ? lines : [...lines, detail]).join(' · ');
}
