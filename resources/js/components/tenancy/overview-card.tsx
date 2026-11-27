import { Link } from '@inertiajs/react';
import type { InertiaLinkProps } from '@inertiajs/react';
import { ArrowRight } from 'lucide-react';
import type { ReactNode } from 'react';
import KpiCard from '@/components/humetria/kpi-card';

/** A figure of the overview (design system: KpiCard): its title, the number, a sentence and the way into the list behind it. */
export default function OverviewCard({
    title,
    figure,
    caption,
    href,
    action,
    children,
}: {
    title: string;
    figure: string;
    caption: string;
    href: NonNullable<InertiaLinkProps['href']>;
    action: string;
    children?: ReactNode;
}) {
    return (
        <KpiCard label={title} value={figure} note={caption}>
            {children}
            <Link
                href={href}
                className="-mb-1 inline-flex min-h-11 w-fit items-center gap-1.5 text-sm font-medium text-primary underline-offset-4 hover:underline"
            >
                {action}
                <ArrowRight aria-hidden className="size-4" />
            </Link>
        </KpiCard>
    );
}
