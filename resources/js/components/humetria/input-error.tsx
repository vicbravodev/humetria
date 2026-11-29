import { CircleAlert } from 'lucide-react';
import type { HTMLAttributes } from 'react';
import { cn } from '@/lib/utils';

/**
 * A field's error, announced as soon as it appears. Its icon says «error» without color (WCAG 1.4.1) and sits on the
 * first line of the message; the message alone is what a screen reader hears.
 */
export default function InputError({
    message,
    className = '',
    ...props
}: HTMLAttributes<HTMLParagraphElement> & { message?: string | undefined }) {
    return message ? (
        <p
            role="alert"
            {...props}
            className={cn(
                'flex items-start gap-1.5 text-sm text-destructive',
                className,
            )}
        >
            <CircleAlert aria-hidden className="mt-0.5 size-4 shrink-0" />
            <span>{message}</span>
        </p>
    ) : null;
}
