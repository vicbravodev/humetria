import type { ReactNode } from 'react';

/** The heading of a group of rows or cards, outside them: small, in capitals, quiet (portal: «Sus solicitudes»). */
export default function GroupHeading({
    id,
    children,
}: {
    id?: string;
    children: ReactNode;
}) {
    return (
        <h2
            id={id}
            className="-mb-2 ml-1 text-caption caps text-muted-foreground"
        >
            {children}
        </h2>
    );
}
