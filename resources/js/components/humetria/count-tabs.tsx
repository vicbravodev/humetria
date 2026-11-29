import { Link } from '@inertiajs/react';
import type { InertiaLinkProps } from '@inertiajs/react';
import { ChevronDown } from 'lucide-react';
import { m } from 'motion/react';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { splitByAction } from '@/lib/count-tabs';
import { GLIDE } from '@/lib/motion';
import { cn } from '@/lib/utils';
import { countPill } from '@/lib/count-pill';

export type CountTab = {
    label: string;
    /** How many the view holds; a view without a count (a form, a document) shows none. */
    count?: number | undefined;
    href: NonNullable<InertiaLinkProps['href']>;
    active: boolean;
    /** With `byAction`: this view is what waits for someone, so it goes first. */
    needsAction?: boolean | undefined;
};

/**
 * The views of one list with how many each holds (Pendientes 42 · Contestaron 18 · Todas 60). Each is a link, so the
 * view lives in the URL and the server pages it. The chip under the open view glides to the one chosen (`GLIDE`, shared
 * layout), even though the page stays: it says «same place, another view»; the list itself changes in place.
 */
export default function CountTabs({
    label,
    tabs,
    byAction = false,
    prefetch = false,
}: {
    /** What the views split, for screen readers: "Estado de las personas". */
    label: string;
    tabs: CountTab[];
    /** What asks for action goes first and a view with none is not drawn as a tab but under «Otros filtros». */
    byAction?: boolean;
    /**
     * Loads a view on hover, so choosing it is instant. Only for lists: never on a view whose GET writes «viewed» to the audit
     * log (results, a case, comments, a program), where a hover would record a look nobody took (MotionGrammarTest).
     */
    prefetch?: boolean;
}) {
    const { shown, hidden } = byAction
        ? splitByAction(tabs)
        : { shown: tabs, hidden: [] };

    return (
        <nav
            aria-label={label}
            className="inline-flex max-w-full gap-0.5 overflow-x-auto rounded-[10px] border bg-muted p-[3px]"
        >
            {shown.map((tab) => (
                <Link
                    key={tab.label}
                    href={tab.href}
                    preserveScroll
                    prefetch={prefetch}
                    aria-current={tab.active ? 'page' : undefined}
                    className={cn(
                        'relative inline-flex h-[38px] shrink-0 items-center gap-2 rounded-sm px-3.5 text-sm font-medium whitespace-nowrap text-muted-foreground transition-[color,scale] duration-fast ease-out before:absolute before:inset-x-0 before:-inset-y-[3px] hover:text-foreground focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring active:scale-[0.97] motion-reduce:active:scale-100',
                        tab.active && 'text-foreground',
                    )}
                >
                    {tab.active && (
                        <m.span
                            aria-hidden
                            data-chip="tab"
                            layoutId={`count-tabs-${label}`}
                            transition={GLIDE}
                            className="absolute inset-0 rounded-sm bg-card shadow-raised"
                        />
                    )}
                    <span className="relative inline-flex items-center gap-2">
                        {tab.label}
                        {tab.count !== undefined && (
                            <span
                                className={cn(
                                    'text-caption leading-5 tabular-nums',
                                    countPill(tab.count),
                                    tab.active
                                        ? 'bg-accent text-primary'
                                        : 'bg-track text-muted-foreground',
                                )}
                            >
                                {tab.count}
                            </span>
                        )}
                    </span>
                </Link>
            ))}
            {hidden.length > 0 && (
                <DropdownMenu modal={false}>
                    <DropdownMenuTrigger className="relative inline-flex h-[38px] shrink-0 items-center gap-1 rounded-sm px-3.5 text-sm font-medium whitespace-nowrap text-muted-foreground transition-colors duration-fast ease-out before:absolute before:inset-x-0 before:-inset-y-[3px] hover:text-foreground focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring">
                        Otros filtros
                        <ChevronDown aria-hidden className="-me-1 size-4" />
                    </DropdownMenuTrigger>
                    <DropdownMenuContent align="end">
                        {hidden.map((tab) => (
                            <DropdownMenuItem key={tab.label} asChild>
                                <Link href={tab.href} preserveScroll>
                                    {tab.label}
                                </Link>
                            </DropdownMenuItem>
                        ))}
                    </DropdownMenuContent>
                </DropdownMenu>
            )}
        </nav>
    );
}
