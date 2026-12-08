import { Link } from '@inertiajs/react';
import { ChevronRight } from 'lucide-react';
import IconTile from '@/components/humetria/icon-tile';
import MovingList from '@/components/humetria/moving-list';
import { sectionIcon } from '@/lib/worker-access/sections';
import type { WorkerSection } from '@/types';
import { Badge } from '@/components/ui/badge';

/**
 * The tools the person has, one big card each (at least 64 px tall, for a thumb), with what waits in it; a long line wraps, never
 * cut off. `plain` (Pendientes, board 5): the page's title says what the list is, so its heading is only for a screen reader, and
 * each card says what waits in its line, without a count.
 */
export default function PortalSectionList({
    sections,
    label,
    plain = false,
}: {
    sections: WorkerSection[];
    /** What the list is, said as its heading. */
    label: string;
    plain?: boolean;
}) {
    if (sections.length === 0) {
        return null;
    }

    return (
        <section className="flex flex-col gap-2">
            <h2
                className={
                    plain
                        ? 'sr-only'
                        : 'text-base font-medium text-muted-foreground'
                }
            >
                {label}
            </h2>
            <MovingList
                items={sections}
                keyOf={(section) => section.key}
                className="flex flex-col gap-3"
            >
                {(section) => (
                    <Link
                        href={section.href}
                        className="flex min-h-16 items-center gap-3.5 card p-6 transition-[background-color,scale] duration-fast ease-out hover:bg-accent active:scale-[0.99] motion-reduce:active:scale-100"
                    >
                        <IconTile icon={sectionIcon(section.key)} />
                        <span className="flex min-w-0 flex-1 flex-col">
                            <span className="text-base font-semibold">
                                {section.label}
                            </span>
                            <span className="text-base text-muted-foreground">
                                {section.description}
                            </span>
                        </span>
                        {!plain &&
                            section.pending !== null &&
                            section.pending > 0 && (
                                <Badge variant="count">
                                    {section.pending}
                                    <span className="sr-only">
                                        {section.pending === 1
                                            ? ' pendiente'
                                            : ' pendientes'}
                                    </span>
                                </Badge>
                            )}
                        <ChevronRight
                            aria-hidden="true"
                            className="size-5 shrink-0 text-muted-foreground"
                        />
                    </Link>
                )}
            </MovingList>
        </section>
    );
}
