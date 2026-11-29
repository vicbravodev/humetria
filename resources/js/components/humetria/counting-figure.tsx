import { useCountTo } from '@/hooks/use-count-to';

/**
 * A figure that counts to its value (Movimiento, «Cifras que cuentan»): as a board opens and when it changes by your action,
 * ≤ 600 ms, in tabular figures, never with reduced motion. A screen reader and the printed page get the final figure only, at
 * once; the count is drawn for the eyes. Counted in the browser, it is masked in a session recording.
 */
export default function CountingFigure({
    value,
    text,
    format,
    ready,
}: {
    value: number;
    /** The exact text of `value`: what shows at rest, is read and is printed. */
    text: string;
    format: (value: number) => string;
    /** Out of view (the landing's pricing): it counts once it arrives. */
    ready?: boolean;
}) {
    const ref = useCountTo(value, {
        text,
        format,
        ...(ready === undefined ? {} : { ready }),
    });

    return (
        <>
            <span
                ref={ref}
                aria-hidden
                className="ph-mask tabular-nums print:hidden"
            >
                {text}
            </span>
            <span className="sr-only print:not-sr-only">{text}</span>
        </>
    );
}
