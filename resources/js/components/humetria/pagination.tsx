import { Link } from '@inertiajs/react';
import { ChevronLeft, ChevronRight } from 'lucide-react';
import type { ReactNode } from 'react';
import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';
import type { Paginated } from '@/types';

/** A page that is turned without an address (a POST with a key): what it holds and how many pages there are. */
export type PageState = Pick<
    Paginated<unknown>,
    'from' | 'to' | 'total' | 'current_page' | 'last_page'
>;

type Shared = {
    label: string;
    /** The buttons' text; a list from the newest says "Ver más recientes" and "Ver más antiguas". */
    previous?: string;
    next?: string;
    /** Stay in view at the bottom while the list scrolls; off inside a form or a smaller block of a page. */
    pinned?: boolean;
    /** The 16 px of the person's portal and the public channel, with the 48 px buttons of the portal. */
    portal?: boolean;
};

type ByAddress = Shared & {
    page: Paginated<unknown>;
    /** Keep what the page holds that is not in its address, like a selection, when turning pages. */
    preserveState?: boolean;
};

type ByHandler = Shared & {
    page: PageState;
    /** Asks for that page; the buttons wait while `busy`. */
    onPage: (page: number) => void;
    busy?: boolean;
};

/**
 * The pages of a list: which rows are on screen and the way to the next ones. Pinned to the bottom of the screen
 * while the list scrolls on a desk (on a phone the bar of the menu floats there, so it follows the list), so turning the
 * page never means scrolling to the end first. Each step is a link to its address, or, with `onPage`, a button for a
 * list whose pages have none (the thread of a complaint followed with its key).
 */
export default function Pagination(props: ByAddress | ByHandler) {
    const {
        page,
        label,
        previous = 'Anteriores',
        next = 'Siguientes',
        pinned = true,
        portal = false,
    } = props;

    if (page.last_page <= 1) {
        return null;
    }

    const step = (to: number, content: ReactNode) => stepTo(props, to, content);

    return (
        <nav
            aria-label={label}
            className={cn(
                'flex flex-wrap items-center justify-between gap-x-4 gap-y-2',
                pinned &&
                    '-mx-4 border-t bg-background px-4 py-3 md:sticky md:bottom-0 md:z-10 md:-mx-10 md:-mb-8 md:px-10 print:static',
            )}
        >
            <p
                className={cn(
                    'text-muted-foreground tabular-nums',
                    portal ? 'text-base' : 'text-sm',
                )}
            >
                {page.from ?? 0}–{page.to ?? 0} de {page.total} · Página{' '}
                {page.current_page} de {page.last_page}
            </p>
            <div className="flex flex-wrap gap-2">
                {step(
                    page.current_page - 1,
                    <>
                        <ChevronLeft aria-hidden="true" />
                        {previous}
                    </>,
                )}
                {step(
                    page.current_page + 1,
                    <>
                        {next}
                        <ChevronRight aria-hidden="true" />
                    </>,
                )}
            </div>
        </nav>
    );
}

/** One step: a link or a button to that page, or the same button disabled when there is no such page. */
function stepTo(props: ByAddress | ByHandler, to: number, content: ReactNode) {
    const size = props.portal === true ? 'h-12 text-base' : undefined;

    if ('onPage' in props) {
        return (
            <Button
                variant="outline"
                className={size}
                disabled={
                    to < 1 || to > props.page.last_page || props.busy === true
                }
                onClick={() => props.onPage(to)}
            >
                {content}
            </Button>
        );
    }

    const href =
        to < props.page.current_page
            ? props.page.prev_page_url
            : props.page.next_page_url;

    return href === null ? (
        <Button variant="outline" className={size} disabled>
            {content}
        </Button>
    ) : (
        <Button variant="outline" className={size} asChild>
            <Link href={href} preserveState={props.preserveState ?? false}>
                {content}
            </Link>
        </Button>
    );
}
