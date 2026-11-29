import { AnimatePresence, m } from 'motion/react';
import type { ReactNode } from 'react';
import { ARRIVE, GLIDE, LEAVE } from '@/lib/motion';

/**
 * A short list of cards whose items come and go by what the person does (what waits for them): one that leaves fades out and
 * its neighbors slide up to close the gap; one that arrives fades in. Nothing moves as the page opens. Never for a table or a
 * paginated list: there the server orders the rows and a new one is not «arriving». With reduced motion it only fades.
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
    return (
        <ul className={className}>
            <AnimatePresence initial={false}>
                {items.map((item) => (
                    <m.li
                        key={keyOf(item)}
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
