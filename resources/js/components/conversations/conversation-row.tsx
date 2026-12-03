import { Link } from '@inertiajs/react';
import Initials from '@/components/humetria/initials';
import { Badge } from '@/components/ui/badge';
import { inboxBadge, inboxQuery } from '@/lib/conversations';
import { cn } from '@/lib/utils';
import { index } from '@/routes/conversations';
import type { InboxFilters, InboxRow } from '@/types';

/**
 * One conversation of the list: the company, when its last message came, what it says and what it waits for. Choosing it
 * opens it (read, in the audit): never on hover, so it has no prefetch.
 */
export default function ConversationRow({
    row,
    filters,
    page,
    open,
}: {
    row: InboxRow;
    filters: InboxFilters;
    page: number;
    open: boolean;
}) {
    const badge = inboxBadge(row);
    const query = {
        ...inboxQuery(filters),
        ...(page > 1 ? { page: String(page) } : {}),
        c: row.id,
    };

    return (
        <li className="border-b last:border-b-0 [&:first-child>a]:rounded-t-xl [&:last-child>a]:rounded-b-xl">
            <Link
                href={index.url({ query })}
                preserveScroll
                aria-current={open ? 'true' : undefined}
                className={cn(
                    'flex gap-3 px-4 py-3.5 text-foreground transition-colors duration-fast hover:bg-muted',
                    open && 'bg-accent hover:bg-accent',
                )}
            >
                <Initials name={row.company} kind="company" />
                <span className="flex min-w-0 flex-1 flex-col gap-0.5">
                    <span className="flex justify-between gap-2">
                        <span className="truncate font-semibold">
                            {row.company}
                        </span>
                        <span className="shrink-0 text-caption text-muted-foreground">
                            {row.time}
                        </span>
                    </span>
                    <span className="truncate text-sm text-muted-foreground">
                        {row.preview ?? row.contact_name}
                    </span>
                    <span>
                        <Badge variant={badge.variant}>{badge.label}</Badge>
                    </span>
                </span>
            </Link>
        </li>
    );
}
