import { Link } from '@inertiajs/react';
import type { InertiaLinkProps } from '@inertiajs/react';
import { ArrowRight } from 'lucide-react';

/**
 * What the overview also counts, under its three KPIs (design system: «Jerarquía por pantalla»): each a row with its
 * title, its figure, the sentence that explains it and the way into its list.
 */
export default function OverviewMore({
    rows,
}: {
    rows: {
        title: string;
        figure: string;
        caption: string;
        href: NonNullable<InertiaLinkProps['href']>;
        action: string;
    }[];
}) {
    return (
        <ul aria-label="También hoy" className="divide-y overflow-hidden card">
            {rows.map((row) => (
                <li key={row.title}>
                    <Link
                        href={row.href}
                        className="flex min-h-11 flex-wrap items-center gap-x-4 gap-y-1 px-6 py-4 hover:bg-muted focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-ring"
                    >
                        <span className="flex min-w-0 flex-[1_1_16rem] flex-col">
                            <span className="font-medium">{row.title}</span>
                            <span className="text-sm text-muted-foreground">
                                {row.caption}
                            </span>
                        </span>
                        <span className="font-semibold tabular-nums">
                            {row.figure}
                        </span>
                        <span className="inline-flex items-center gap-1.5 text-sm font-medium text-primary">
                            {row.action}
                            <ArrowRight aria-hidden className="size-4" />
                        </span>
                    </Link>
                </li>
            ))}
        </ul>
    );
}
