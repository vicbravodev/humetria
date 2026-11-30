import { Link } from '@inertiajs/react';
import type { LucideIcon } from 'lucide-react';
import { ChevronRight } from 'lucide-react';
import IconTile from '@/components/humetria/icon-tile';
import { Badge } from '@/components/ui/badge';

/**
 * One task of the person's Ley Silla page (board SillaHub): a big card (at least 64 px, for a thumb) that opens its own
 * screen, with what it is, one line, an optional tag (voluntary, anonymous) and a badge when it waits for them.
 */
export default function PortalTaskCard({
    task,
}: {
    task: {
        href: string;
        icon: LucideIcon;
        title: string;
        description: string;
        tag?: { icon: LucideIcon; label: string };
        waiting?: boolean;
    };
}) {
    return (
        <li>
            <Link
                href={task.href}
                className="flex min-h-16 items-center gap-3.5 card p-6 transition-[background-color,scale] duration-fast ease-out hover:bg-accent focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring active:scale-[0.99] motion-reduce:active:scale-100"
            >
                <IconTile icon={task.icon} />
                <span className="flex min-w-0 flex-1 flex-col">
                    <span className="text-base font-semibold">
                        {task.title}
                    </span>
                    <span className="text-base text-muted-foreground">
                        {task.description}
                    </span>
                    {task.tag !== undefined && (
                        <span className="mt-1 flex items-center gap-1.5 text-base text-muted-foreground">
                            <task.tag.icon aria-hidden className="size-4" />
                            {task.tag.label}
                        </span>
                    )}
                </span>
                {task.waiting === true && (
                    <Badge variant="count">
                        1<span className="sr-only"> pendiente</span>
                    </Badge>
                )}
                <ChevronRight
                    aria-hidden
                    className="size-5 shrink-0 text-muted-foreground"
                />
            </Link>
        </li>
    );
}
