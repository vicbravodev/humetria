import { Link } from '@inertiajs/react';
import { Badge } from '@/components/ui/badge';
import { startsText } from '@/lib/attendance/person-summary';
import type { OverviewPerson } from '@/types';

/**
 * What a row says of a person with no schedule the week shown: when theirs starts, if it is already there, or that they
 * have none, with the way to fix it.
 */
export default function ScheduleNote({
    person,
    href,
}: {
    person: Pick<OverviewPerson, 'hasSchedule' | 'scheduleStartsOn'>;
    href: string;
}) {
    if (person.scheduleStartsOn !== null) {
        return (
            <Link
                href={href}
                className="inline-flex min-h-11 items-center text-sm text-muted-foreground underline-offset-4 hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring md:min-h-0"
            >
                {startsText(person.scheduleStartsOn)}
            </Link>
        );
    }

    return person.hasSchedule ? null : (
        <Badge
            asChild
            variant="warning"
            className="relative after:absolute after:inset-x-0 after:-inset-y-2.5 after:content-['']"
        >
            <Link
                href={href}
                title="Sin horario acordado se cuenta con 8 h al día y domingo de descanso: fija el suyo."
            >
                Sin horario
            </Link>
        </Badge>
    );
}
