import { Link } from '@inertiajs/react';
import { ChevronRight } from 'lucide-react';
import type { ReactNode } from 'react';
import { cn } from '@/lib/utils';

/**
 * A row of a `GroupedList`, 56 px at least: what it is and its state, a line under it, the figure at its right on one line,
 * and «›» when it opens something (`href`). The whole row is the target.
 */
export default function ListRow({
    title,
    badge,
    meta,
    value,
    href,
}: {
    title: ReactNode;
    badge?: ReactNode;
    meta?: ReactNode;
    value?: ReactNode;
    href?: string;
}) {
    const body = (
        <>
            <span className="flex min-w-0 flex-1 flex-col gap-0.5">
                <span className="flex flex-wrap items-center gap-x-2 gap-y-1">
                    <span className="min-w-0 font-medium break-words">
                        {title}
                    </span>
                    {badge}
                </span>
                {meta !== undefined && (
                    <span className="truncate text-meta text-muted-foreground">
                        {meta}
                    </span>
                )}
            </span>
            {value !== undefined && (
                <span className="shrink-0 whitespace-nowrap tabular-nums">
                    {value}
                </span>
            )}
            {href !== undefined && (
                <ChevronRight
                    aria-hidden
                    className="size-5 shrink-0 text-muted-foreground"
                />
            )}
        </>
    );
    const row = 'flex min-h-14 items-center gap-3 px-4 py-3';

    return (
        <li>
            {href === undefined ? (
                <div className={row}>{body}</div>
            ) : (
                <Link
                    href={href}
                    className={cn(
                        row,
                        'transition-colors duration-150 ease-out hover:bg-accent/50 focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-ring',
                    )}
                >
                    {body}
                </Link>
            )}
        </li>
    );
}
