import { Link } from '@inertiajs/react';
import type { InertiaLinkProps } from '@inertiajs/react';
import { ChevronLeft, ChevronRight } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { weekLinkLabel } from '@/lib/attendance/overview';

/**
 * The week before and the one after, each named by its days («Semana del 16 al 22 de nov»), at the address `to` gives for
 * its Monday (the page keeps there what it filters): the next one only once it started.
 */
export default function WeekSwitch({
    week,
    to,
}: {
    week: { previous: string; next: string | null };
    to: (start: string) => NonNullable<InertiaLinkProps['href']>;
}) {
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
