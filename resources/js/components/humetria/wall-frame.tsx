import type { ReactNode } from 'react';
import Logo from '@/components/humetria/logo';
import { cn } from '@/lib/utils';

/**
 * The frame of a work center's tablet on the wall (boards P5 and «Tableta»), read from 1 or 2 m away: its header (the
 * center and its clock) at the top, the step in the middle, and Humetría's seal at the foot. A `status` puts the seal at the
 * right with the status at its left (`null`: nothing there now); without one the seal is centered. The step sits `centered`
 * in the free space or at the top, where a long one starts.
 */
export default function WallFrame({
    header,
    status,
    centered = true,
    className,
    children,
}: {
    header: ReactNode;
    status?: ReactNode;
    centered?: boolean;
    /** The padding of the screen, when a step needs more room than the default. */
    className?: string;
    children: ReactNode;
}) {
    return (
        <main
            className={cn(
                'flex min-h-dvh flex-col gap-8 bg-background p-6 text-foreground sm:p-10',
                className,
            )}
        >
            {header}
            <section
                className={cn(
                    'flex flex-1',
                    centered ? 'items-center' : 'items-start',
                )}
            >
                {children}
            </section>
            <footer
                className={cn(
                    'flex',
                    status === undefined
                        ? 'justify-center'
                        : 'items-center justify-between gap-4',
                )}
            >
                {status === undefined ? null : (status ?? <span />)}
                <Logo kind="seal" className="h-4" />
            </footer>
        </main>
    );
}
