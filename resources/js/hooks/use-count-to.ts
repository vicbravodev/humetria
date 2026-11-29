import { animate, useReducedMotion } from 'motion/react';
import { useLayoutEffect, useRef } from 'react';
import { COUNT, countFrom } from '@/lib/motion';

type Count = {
    /** The exact text of the value, as the page gives it: where the count ends. */
    text: string;
    /** How a figure on the way reads (the same units as `text`). */
    format: (value: number) => string;
    /** False while the figure is out of view: it waits on its final value and counts when it arrives. */
    ready?: boolean;
};

/**
 * Counts the text of an element to `target`, writing straight to it (no render per frame): from the figure it showed when the
 * value changes, from 70 % of it as it opens (lib/motion.ts). It writes before the first paint, so the page never shows the
 * final figure and then a smaller one; on the server, and with reduced motion, it is the figure itself.
 */
export function useCountTo(
    target: number,
    { text, format, ready = true }: Count,
) {
    const ref = useRef<HTMLSpanElement>(null);
    const shown = useRef<number | null>(null);
    const formatOf = useRef(format);
    const still = useReducedMotion() === true;

    // The latest way to write a figure, for a count already running (an inline function changes every render).
    useLayoutEffect(() => {
        formatOf.current = format;
    });

    useLayoutEffect(() => {
        const node = ref.current;
        const from = countFrom(shown.current, target);

        if (node === null || !ready) {
            return;
        }

        if (still || from === target) {
            shown.current = target;
            node.textContent = text;

            return;
        }

        node.textContent = formatOf.current(from);
        const controls = animate(from, target, {
            ...COUNT,
            onUpdate: (value) => {
                shown.current = value;
                node.textContent = formatOf.current(Math.round(value));
            },
            onComplete: () => {
                node.textContent = text;
            },
        });

        return () => controls.stop();
    }, [target, text, ready, still]);

    return ref;
}
