import type { ReactNode } from 'react';

/**
 * Rows grouped in one card, a hairline between them (portal: lienzo PortalMisGastos): the list of an app, each row its own
 * target. Its heading, if any, goes outside the card, above it.
 */
export default function GroupedList({
    label,
    children,
}: {
    /** What the list is, for whoever does not see its heading. */
    label?: string;
    children: ReactNode;
}) {
    return (
        <ul
            aria-label={label}
            className="divide-y overflow-hidden rounded-[14px] border bg-card"
        >
            {children}
        </ul>
    );
}
