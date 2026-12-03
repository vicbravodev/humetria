import { useLayoutEffect, useRef, type RefObject } from 'react';

type Anchor = { id: string; top: number };

/**
 * Keeps one message where it was in a scrolling list while more come above it: `hold` takes the first one in view (by its
 * `data-message`) and how far it sat from the top; every render puts it back there, whatever arrived meanwhile (a newer one
 * from the refresh included); `release`, once the request is over (done, failed or cancelled), lets the list go.
 */
export function useMessageAnchor(
    list: RefObject<HTMLElement | null>,
    changes: unknown,
): { hold: () => void; release: () => void } {
    const anchor = useRef<Anchor | null>(null);

    const hold = () => {
        const element = list.current;

        if (element === null) {
            return;
        }

        const top = element.getBoundingClientRect().top;
        const first = Array.from(
            element.querySelectorAll<HTMLElement>('[data-message]'),
        ).find((item) => item.getBoundingClientRect().bottom > top);

        anchor.current =
            first === undefined
                ? null
                : {
                      id: first.dataset['message'] ?? '',
                      top: first.getBoundingClientRect().top - top,
                  };
    };

    // After the render the request's answer brings, not before it: the frame comes once React has drawn it.
    const release = () => {
        requestAnimationFrame(() => {
            anchor.current = null;
        });
    };

    useLayoutEffect(() => {
        const element = list.current;
        const kept = anchor.current;
        const item =
            kept === null
                ? null
                : (element?.querySelector<HTMLElement>(
                      `[data-message="${kept.id}"]`,
                  ) ?? null);

        if (element !== null && kept !== null && item !== null) {
            element.scrollBy({
                top:
                    item.getBoundingClientRect().top -
                    element.getBoundingClientRect().top -
                    kept.top,
            });
        }
    }, [list, changes]);

    return { hold, release };
}
