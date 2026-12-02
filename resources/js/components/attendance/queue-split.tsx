import { Link, type InertiaLinkProps } from '@inertiajs/react';
import { ChevronLeft } from 'lucide-react';
import type { ReactNode } from 'react';
import { useChosenRequest } from '@/hooks/use-chosen-request';
import { cn } from '@/lib/utils';

/**
 * The list and its panel (board Corrección): from 1240 px the list at the left and the one in view at its right; narrower,
 * the list is the page and a chosen row opens in its own, with the way back to the list. With nothing in view the list
 * takes the whole width.
 */
export default function QueueSplit({
    list,
    detail,
    back,
    backLabel,
}: {
    list: ReactNode;
    detail: ReactNode;
    /** The list as it was: its tab, search and page. */
    back: NonNullable<InertiaLinkProps['href']>;
    /** «Todas las solicitudes». */
    backLabel: string;
}) {
    const chosen = useChosenRequest(detail !== null);

    return (
        <div
            className={cn(
                'grid items-start gap-5',
                detail !== null && 'wide:grid-cols-[340px_minmax(0,1fr)]',
            )}
        >
            <div className={cn('min-w-0', chosen && 'max-wide:hidden')}>
                {list}
            </div>
            {detail !== null && (
                <div
                    className={cn(
                        'flex min-w-0 flex-col gap-4',
                        !chosen && 'max-wide:hidden',
                    )}
                >
                    <Link
                        href={back}
                        className="inline-flex min-h-11 items-center gap-1.5 self-start font-medium text-primary underline-offset-4 hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring wide:hidden"
                    >
                        <ChevronLeft aria-hidden className="size-4" />
                        {backLabel}
                    </Link>
                    {detail}
                </div>
            )}
        </div>
    );
}
