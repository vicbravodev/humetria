import { useEffect, useRef, useState, type RefObject } from 'react';

const THRESHOLD = 48;

/**
 * Keeps a scrolling list anchored to its end while it grows (new items, or with `onGrow` a photo inside that finished
 * loading) or gets shorter, unless the person scrolled up: then it leaves them where they are and says there is more below, so a button can
 * take them back.
 */
export function useStickToBottom(
    list: RefObject<HTMLElement | null>,
    changes: unknown,
): {
    atEnd: boolean;
    scrollToEnd: () => void;
    onScroll: () => void;
    onGrow: () => void;
} {
    const [atEnd, setAtEnd] = useState(true);
    const stuck = useRef(true);

    const scrollToEnd = () => {
        const element = list.current;

        if (element !== null) {
            element.scrollTo({ top: element.scrollHeight, behavior: 'smooth' });
            stuck.current = true;
            setAtEnd(true);
        }
    };

    const onScroll = () => {
        const element = list.current;

        if (element !== null) {
            const near =
                element.scrollHeight -
                    element.scrollTop -
                    element.clientHeight <
                THRESHOLD;

            stuck.current = near;
            setAtEnd(near);
        }
    };

    // Something inside grew once loaded (a photo, a video), after the list was held at its end: it stays there.
    const onGrow = () => {
        const element = list.current;

        if (element !== null && stuck.current) {
            element.scrollTo({ top: element.scrollHeight });
        }
    };

    // The list itself gets shorter (a smaller window, the keyboard of a phone): held at the end, it stays there.
    useEffect(() => {
        const observer = new ResizeObserver(() => {
            if (stuck.current) {
                list.current?.scrollTo({ top: list.current.scrollHeight });
            }
        });

        if (list.current !== null) {
            observer.observe(list.current);
        }

        return () => observer.disconnect();
    }, [list]);

    useEffect(() => {
        if (stuck.current) {
            list.current?.scrollTo({ top: list.current.scrollHeight });
        }
    }, [list, changes]);

    return { atEnd, scrollToEnd, onScroll, onGrow };
}
