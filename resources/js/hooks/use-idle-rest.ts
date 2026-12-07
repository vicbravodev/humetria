import { useEffect, useRef, useState } from 'react';
import { idleDeadline } from '@/lib/signatures/tablet-idle';

// Scrolling counts too: reading a long document is use. `scroll` does not bubble, so it is heard on the way down.
const TOUCHES = ['pointerdown', 'keydown', 'input', 'wheel', 'scroll'] as const;

/**
 * Clears a step of the center's tablet after `seconds` without a touch (a tap, a key, typing or scrolling restarts the count); null never.
 * Gives the seconds left, for a step that says when it clears. A new `key` (the step) starts the count again.
 */
export function useIdleRest(
    seconds: number | null,
    key: string,
    onRest: () => void,
): number | null {
    const [count, setCount] = useState({ key, left: seconds });
    const latest = useRef(onRest);

    useEffect(() => {
        latest.current = onRest;
    });

    useEffect(() => {
        if (seconds === null) {
            return;
        }

        let last = Date.now();
        const touched = () => {
            last = Date.now();
            setCount({ key, left: seconds });
        };
        TOUCHES.forEach((type) =>
            document.addEventListener(type, touched, {
                capture: true,
                passive: true,
            }),
        );
        const tick = window.setInterval(() => {
            const now = Date.now();
            setCount({
                key,
                left: Math.max(0, Math.ceil(seconds - (now - last) / 1000)),
            });

            if (idleDeadline(last, now, seconds * 1000)) {
                window.clearInterval(tick);
                latest.current();
            }
        }, 250);

        return () => {
            TOUCHES.forEach((type) =>
                document.removeEventListener(type, touched, { capture: true }),
            );
            window.clearInterval(tick);
        };
    }, [seconds, key]);

    return seconds === null || count.key !== key ? seconds : count.left;
}
