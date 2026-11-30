import { Link } from '@inertiajs/react';
import type { InertiaLinkProps } from '@inertiajs/react';
import { ChevronDown } from 'lucide-react';
import { m } from 'motion/react';
import type { KeyboardEvent, ReactNode } from 'react';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { useTabTrack } from '@/hooks/use-tab-track';
import { countPill } from '@/lib/count-pill';
import { splitByAction, tabAfterKey } from '@/lib/count-tabs';
import { counterClass } from '@/lib/counter';
import { GLIDE } from '@/lib/motion';
import { cn } from '@/lib/utils';

export type CountTab = {
    label: string;
    /** How many the view holds; a view without a count (a form, a document) shows none. */
    count?: number | undefined;
    href: NonNullable<InertiaLinkProps['href']>;
    active: boolean;
    /** With `byAction`: this view is what waits for someone, so it goes first. */
    needsAction?: boolean | undefined;
};

/** A view that switches inside the page, without an address. */
export type CountView<K extends string> = {
    key: K;
    label: string;
    count?: number | undefined;
};

type LinkTabs = {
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
};

type ButtonTabs<K extends string> = {
    label: string;
    views: CountView<K>[];
    selected: K;
    onSelect: (key: K) => void;
    /** Names the tabs and their panel: `{id}-tab-{key}` and `{id}-panel`. */
    id: string;
    /** The open view, inside its tabpanel. */
    children: ReactNode;
};

const TRACK =
    'inline-flex max-w-full gap-0.5 overflow-x-auto scroll-fade-x rounded-lg border bg-muted p-[3px]';
const TAB =
    'relative inline-flex h-[38px] shrink-0 items-center gap-2 rounded-sm px-3.5 text-sm font-medium whitespace-nowrap text-muted-foreground transition-[color,scale] duration-fast ease-out before:absolute before:inset-x-0 before:-inset-y-[3px] hover:text-foreground focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring active:scale-[0.97] motion-reduce:active:scale-100';
const ACTIVE = 'bg-card text-foreground shadow-raised';

const counter = (count: number | undefined, active: boolean) =>
    count !== undefined && (
        <span
            className={counterClass(
                active ? 'accent' : 'track',
                countPill(count),
            )}
        >
            {count}
        </span>
    );

/**
 * The views of one list with how many each holds (Pendientes 42 · Contestaron 18 · Todas 60). With `tabs`, each is a
 * link, so the view lives in the URL and the server pages it. With `views`, they switch inside the page (a cut of a
 * survey, the parts of a record): a tablist whose arrows, Home and End move along it, and the open view in its tabpanel.
 * Between links, the chip under the open view glides to the one chosen (`GLIDE`, shared layout), even though the page
 * stays: it says «same place, another view»; the list itself changes in place.
 */
export default function CountTabs<K extends string>(
    props: LinkTabs | ButtonTabs<K>,
) {
    // Only the links' track can outgrow the page (Pendientes has a tab per tool); the views' stay few.
    const track = useTabTrack<HTMLElement>(
        'views' in props
            ? undefined
            : props.tabs.find((tab) => tab.active)?.label,
    );

    if ('views' in props) {
        return viewTabs(props);
    }

    const { label, tabs, byAction = false, prefetch = false } = props;
    const { shown, hidden } = byAction
        ? splitByAction(tabs)
        : { shown: tabs, hidden: [] };

    return (
        <nav ref={track} aria-label={label} className={TRACK}>
            {shown.map((tab) => (
                <Link
                    key={tab.label}
                    href={tab.href}
                    preserveScroll
                    prefetch={prefetch}
                    aria-current={tab.active ? 'page' : undefined}
                    className={cn(TAB, tab.active && 'text-foreground')}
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
                        {counter(tab.count, tab.active)}
                    </span>
                </Link>
            ))}
            {hidden.length > 0 && (
                <DropdownMenu modal={false}>
                    <DropdownMenuTrigger className={cn(TAB, 'gap-1')}>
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

/** The views as buttons of a tablist, with the open one's panel under them. */
function viewTabs<K extends string>({
    label,
    views,
    selected,
    onSelect,
    id,
    children,
}: ButtonTabs<K>) {
    const move = (event: KeyboardEvent<HTMLDivElement>) => {
        const index = views.findIndex((view) => view.key === selected);
        const next = tabAfterKey(event.key, index, views.length);
        const view = next === null ? undefined : views[next];

        if (next === null || view === undefined) {
            return;
        }

        event.preventDefault();
        onSelect(view.key);
        event.currentTarget
            .querySelectorAll<HTMLButtonElement>('[role="tab"]')
            [next]?.focus();
    };

    return (
        <>
            <div
                role="tablist"
                aria-label={label}
                className={cn(TRACK, 'self-start')}
                onKeyDown={move}
            >
                {views.map((view) => {
                    const active = view.key === selected;

                    return (
                        <button
                            key={view.key}
                            type="button"
                            role="tab"
                            id={`${id}-tab-${view.key}`}
                            aria-selected={active}
                            aria-controls={`${id}-panel`}
                            tabIndex={active ? 0 : -1}
                            onClick={() => onSelect(view.key)}
                            className={cn(TAB, active && ACTIVE)}
                        >
                            {view.label}
                            {counter(view.count, active)}
                        </button>
                    );
                })}
            </div>
            <div
                role="tabpanel"
                id={`${id}-panel`}
                aria-labelledby={`${id}-tab-${selected}`}
                tabIndex={0}
                className="focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
            >
                {children}
            </div>
        </>
    );
}
