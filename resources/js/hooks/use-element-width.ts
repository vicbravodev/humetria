import { useLayoutEffect, useRef, useState } from 'react';

/** The width in px of the element the ref is put on, kept as it changes; the first measure lands before the first paint. */
export function useElementWidth<T extends HTMLElement>() {
    const ref = useRef<T>(null);
    const [width, setWidth] = useState(0);

    useLayoutEffect(() => {
        const element = ref.current;

        if (element === null) {
            return;
        }

        setWidth(element.getBoundingClientRect().width);
        const observer = new ResizeObserver(([entry]) => {
            if (entry !== undefined) {
                setWidth(entry.contentRect.width);
            }
        });
        observer.observe(element);

        return () => observer.disconnect();
    }, []);

    return { ref, width };
}
