import { Link } from '@inertiajs/react';
import Initials from '@/components/humetria/initials';
import { Badge } from '@/components/ui/badge';
import { referralChip } from '@/lib/referral';
import { cn } from '@/lib/utils';
import type { ScreenedPerson } from '@/types';

/** One person of the list (board V4-N035-Canalizacion): who they are and where their channeling stands; it opens them. */
export default function ScreenedRow({
    person,
    href,
    open,
}: {
    person: ScreenedPerson;
    href: string;
    open: boolean;
}) {
    const chip = referralChip(person.referral);

    return (
        <li>
            <Link
                href={href}
                preserveScroll
                preserveState
                aria-current={open ? 'true' : undefined}
                className={cn(
                    'grid min-h-[68px] grid-cols-[32px_minmax(0,1fr)_auto] items-center gap-3 border-t px-5 py-3 transition-colors duration-instant ease-out hover:bg-muted focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-ring active:bg-accent',
                    open && 'bg-accent',
                )}
            >
                <Initials name={person.name} className="size-8 text-caption" />
                <span className="min-w-0">
                    <span className="block font-medium">{person.name}</span>
                    <span className="block text-sm text-muted-foreground">
                        {[person.jobTitle, person.area]
                            .filter((part) => part !== '')
                            .join(' · ')}
                    </span>
                </span>
                <Badge
                    variant={chip.tone === 'pending' ? 'warning' : 'default'}
                >
                    {chip.label}
                </Badge>
            </Link>
        </li>
    );
}
