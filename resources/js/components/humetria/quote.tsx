import type { ReactNode } from 'react';
import { cn } from '@/lib/utils';

/**
 * What a person said, in their words (a comment of a survey, what a complaint tells, the reason to dispute a week, an
 * accident): a 2 px border in `border` and a 16 px indent, in the body of the page, its line breaks kept. `by` says who
 * wrote it and when, under it in muted. `className` only places it (a `ph-mask` to hide it from a recording).
 */
export default function Quote({
    children,
    by,
    className,
}: {
    children: ReactNode;
    by?: ReactNode;
    className?: string;
}) {
    return (
        <blockquote
            data-slot="quote"
            className={cn(
                'border-l-2 border-border pl-4 text-pretty whitespace-pre-line',
                className,
            )}
        >
            {children}
            {by !== undefined && (
                <footer className="mt-1 text-sm whitespace-normal text-muted-foreground">
                    {by}
                </footer>
            )}
        </blockquote>
    );
}
