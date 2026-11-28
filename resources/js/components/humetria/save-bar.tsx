import type { ReactNode } from 'react';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { cn } from '@/lib/utils';

/**
 * The bar of saving that floats at the bottom of the screen while a form scrolls (board Roles 7c; lienzo Ajustes de Gastos):
 * what changed at the left, «Descartar» when there is something to undo and the submit at the right. It sits above the
 * menu bar of a phone and above the round buttons of Humi and the first steps, which keep their places. A screen whose
 * summary column holds the button from a wide screen up hides it there with `className`.
 */
export default function SaveBar({
    status,
    label,
    processing,
    onDiscard,
    className,
}: {
    status: ReactNode;
    label: string;
    processing: boolean;
    /** Puts the form back as it was saved; without it there is no «Descartar». */
    onDiscard?: (() => void) | undefined;
    className?: string | undefined;
}) {
    return (
        <div
            className={cn(
                'sticky bottom-[calc(var(--tab-bar-clearance)+3.75rem)] z-20 flex flex-wrap items-center justify-end gap-2 card py-2 pr-2 pl-4 shadow-float md:bottom-20',
                className,
            )}
        >
            <p
                aria-live="polite"
                className={cn(
                    'flex-[1_1_9rem] pr-1 text-sm text-muted-foreground',
                    // With two buttons a phone gives the words their own line and keeps the buttons together.
                    onDiscard !== undefined && 'max-sm:basis-full',
                )}
            >
                {status}
            </p>
            {onDiscard !== undefined && (
                <Button type="button" variant="ghost" onClick={onDiscard}>
                    Descartar
                </Button>
            )}
            <Button type="submit" disabled={processing} data-test="save-bar">
                {processing && <Spinner />}
                {label}
            </Button>
        </div>
    );
}
