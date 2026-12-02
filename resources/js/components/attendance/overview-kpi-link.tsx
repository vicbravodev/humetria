import { Link } from '@inertiajs/react';
import { Button } from '@/components/ui/button';

/** The way from a figure into the list behind it, already filtered: a quiet link, never a second primary. */
export default function OverviewKpiLink({
    href,
    children,
}: {
    href: string;
    children: string;
}) {
    return (
        <Button asChild variant="link" className="mt-auto self-start px-0">
            <Link href={href} preserveScroll>
                {children}
            </Link>
        </Button>
    );
}
