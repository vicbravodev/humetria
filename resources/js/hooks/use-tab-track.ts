import { useEffect } from 'react';
import { useScrollEdges } from '@/hooks/use-scroll-edges';

/** Room left between the chosen tab and the edge of the track, past the 64 px the end fades (`scroll-fade-x`). */
const CLEAR = 72;

/**
 * The track of a row of tabs that may not fit (CountTabs): it fades where more tabs continue (`scroll-fade-x`), and opened
 * on a tab past its edge (a link to `?tool=…`), it slides that tab into sight without scrolling the page, and again when the
 * track narrows under it (a window made smaller, a phone turned).
 */
export function useTabTrack<T extends HTMLElement>(chosen: string | undefined) {
    const ref = useScrollEdges<T>('x');

    useEffect(() => {
        const track = ref.current;
        const tab = track?.querySelector<HTMLElement>(
            '[aria-current="page"], [aria-selected="true"]',
        );

        if (track === null || tab === null || tab === undefined) {
            return;
        }

        const reveal = () => {
            const edges = track.getBoundingClientRect();
            const box = tab.getBoundingClientRect();

            if (box.right > edges.right) {
                track.scrollLeft += box.right - edges.right + CLEAR;
            } else if (box.left < edges.left) {
                track.scrollLeft -= edges.left - box.left + CLEAR;
            }
        };
        const observer = new ResizeObserver(reveal);
        observer.observe(track);
        reveal();

        return () => observer.disconnect();
    }, [ref, chosen]);

    return ref;
}
