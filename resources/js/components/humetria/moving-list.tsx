import { AnimatePresence, m } from 'motion/react';
import { useEffect, useRef } from 'react';
import type { ReactNode } from 'react';
import { ARRIVE, GLIDE, LEAVE } from '@/lib/motion';
import { neighborAfterLeaving } from '@/lib/moving-list';

const FOCUSABLE = 'a[href], button:not([disabled]), input, select, textarea';

/**
 * A short list of cards whose items come and go by what the person does (what waits for them): one that leaves fades out and
 * its neighbors slide up to close the gap; one that arrives fades in. Nothing moves as the page opens. Never for a table or a
 * paginated list: there the server orders the rows and a new one is not «arriving». With reduced motion it only fades.
 * When the item that had the focus leaves, the focus goes to the one that takes its place (or the one above, or the list),
 * never to the body.
 */
export default function MovingList<T>({
    items,
    keyOf,
    children,
    className,
}: {
    items: T[];
    keyOf: (item: T) => string;
    children: (item: T) => ReactNode;
    className?: string;
}) {
    const list = useRef<HTMLUListElement>(null);
    const nodes = useRef(new Map<string, HTMLLIElement>());
    const shown = useRef<string[]>([]);
    const keys = items.map(keyOf);
    const joined = keys.join('\n');

    useEffect(() => {
        const now = joined === '' ? [] : joined.split('\n');
        const before = shown.current;
        shown.current = now;
        const leaving = before.find(
            (key) =>
                !now.includes(key) &&
                nodes.current.get(key)?.contains(document.activeElement) ===
                    true,
        );

        if (leaving === undefined) {
            return;
        }

        const neighbor = neighborAfterLeaving(before, now, leaving);
        const target =
            (neighbor === null
                ? null
                : nodes.current
                      .get(neighbor)
                      ?.querySelector<HTMLElement>(FOCUSABLE)) ?? list.current;
        target?.focus({ preventScroll: true });
    }, [joined]);

    return (
        <ul ref={list} tabIndex={-1} className={className}>
            <AnimatePresence initial={false}>
                {items.map((item) => (
                    <m.li
                        key={keyOf(item)}
                        ref={(node: HTMLLIElement | null) => {
                            if (node === null) {
                                nodes.current.delete(keyOf(item));
                            } else {
                                nodes.current.set(keyOf(item), node);
                            }
                        }}
                        layout="position"
                        initial={{ opacity: 0 }}
                        animate={{ opacity: 1, transition: ARRIVE }}
                        exit={{ opacity: 0, transition: LEAVE }}
                        transition={{ layout: GLIDE }}
                    >
                        {children(item)}
                    </m.li>
                ))}
            </AnimatePresence>
        </ul>
    );
}
