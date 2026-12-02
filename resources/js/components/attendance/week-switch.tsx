import { Link } from '@inertiajs/react';
import { ChevronLeft, ChevronRight } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { overviewQuery, weekLinkLabel } from '@/lib/attendance/overview';
import type { OverviewFilters } from '@/lib/attendance/overview';
import { index } from '@/routes/tenant/attendance';
import type { OverviewWeek } from '@/types';

/**
 * The week before and the one after, each named by its days («Semana del 16 al 22 de nov»), keeping the center, the tab and
 * the search: the next one only once it started.
 */
export default function WeekSwitch({
    week,
    filters,
}: {
    week: OverviewWeek;
    filters: Omit<OverviewFilters, 'week'>;
}) {
    const tenantSlug = useTenantSlug();
    const to = (start: string) =>
        index(tenantSlug, {
            query: overviewQuery({ ...filters, week: start }),
        });

    return (
        <nav
            aria-label="Otras semanas"
            className="flex flex-wrap gap-2 max-sm:w-full max-sm:flex-col"
        >
            <Button asChild variant="outline" className="max-sm:w-full">
                <Link href={to(week.previous)} preserveScroll>
                    <ChevronLeft aria-hidden />
                    {weekLinkLabel(week.previous)}
                </Link>
            </Button>
            {week.next !== null && (
                <Button asChild variant="outline" className="max-sm:w-full">
                    <Link href={to(week.next)} preserveScroll>
                        {weekLinkLabel(week.next)}
                        <ChevronRight aria-hidden />
                    </Link>
                </Button>
            )}
        </nav>
    );
}
