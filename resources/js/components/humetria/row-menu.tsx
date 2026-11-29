import { Link } from '@inertiajs/react';
import type { InertiaLinkProps } from '@inertiajs/react';
import { Ellipsis } from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { useRef } from 'react';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';

export type RowMenuItem = {
    label: string;
    icon?: LucideIcon;
    /** A link, or a handler when the action is not a page. */
    href?: NonNullable<InertiaLinkProps['href']>;
    onSelect?: () => void;
    /**
     * Sent once the menu has closed, instead of on select: a request that redraws the page mid-animation leaves the
     * menu unable to open again.
     */
    afterClose?: () => void;
    /** The one that cannot be undone: apart, in the destructive color. */
    destructive?: boolean;
    /** In the group apart at the end without being destructive (a company's read only, beside suspend and archive). */
    apart?: boolean;
};

/**
 * «Más acciones» of a table row: a 44 px icon button that opens what the row can do besides its main link (the whole
 * row is the link; at most one text button stays beside it). In a page header (`header`) the button is `outline`, like
 * the actions beside it. An item that opens its own dialog sets it open in `onSelect`: the menu is not modal, so the
 * dialog takes the focus as the menu closes. What is destructive or `apart` goes last, after a separator.
 */
export default function RowMenu({
    label,
    items,
    test,
    'data-tour': tour,
    header = false,
}: {
    /** Says whose row it is, for screen readers: "Acciones de Ana Pérez". */
    label: string;
    items: RowMenuItem[];
    /** The data-test of the button, for the browser tests. */
    test?: string;
    /** The data-tour of the button, where the guided demo points. */
    'data-tour'?: string;
    /** The «⋯» of a page header, beside its other actions. */
    header?: boolean;
}) {
    const pending = useRef<(() => void) | null>(null);
    const last = (item: RowMenuItem) =>
        item.destructive === true || item.apart === true;
    const regular = items.filter((item) => !last(item));
    const destructive = items.filter(last);
    const body = (item: RowMenuItem) => {
        const Icon = item.icon;

        return (
            <>
                {Icon !== undefined && <Icon aria-hidden />}
                {item.label}
            </>
        );
    };
    const entry = (item: RowMenuItem) => (
        <DropdownMenuItem
            key={item.label}
            asChild={item.href !== undefined}
            // 32 px to the eye, 44 px to the finger: a phone opens these menus too.
            className="touch-hit"
            variant={item.destructive === true ? 'destructive' : 'default'}
            onSelect={() => {
                item.onSelect?.();
                pending.current = item.afterClose ?? null;
            }}
        >
            {item.href === undefined ? (
                body(item)
            ) : (
                <Link href={item.href}>{body(item)}</Link>
            )}
        </DropdownMenuItem>
    );

    return (
        <DropdownMenu modal={false}>
            <DropdownMenuTrigger asChild>
                <Button
                    variant={header ? 'outline' : 'ghost'}
                    size="icon"
                    aria-label={label}
                    data-slot="row-menu"
                    data-test={test}
                    data-tour={tour}
                    className={
                        header
                            ? undefined
                            : 'text-muted-foreground hover:text-foreground data-[state=open]:bg-accent data-[state=open]:text-foreground'
                    }
                >
                    <Ellipsis className="size-5" />
                </Button>
            </DropdownMenuTrigger>
            <DropdownMenuContent
                align="end"
                className="min-w-44"
                onCloseAutoFocus={() => {
                    const send = pending.current;

                    pending.current = null;
                    send?.();
                }}
            >
                {regular.map(entry)}
                {regular.length > 0 && destructive.length > 0 && (
                    <DropdownMenuSeparator />
                )}
                {destructive.map(entry)}
            </DropdownMenuContent>
        </DropdownMenu>
    );
}
