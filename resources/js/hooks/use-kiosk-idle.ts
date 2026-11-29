import { useEffect, useRef, useState } from 'react';
import { reopenKiosk } from '@/hooks/use-kiosk-reset';
import { kioskIdleStage } from '@/lib/kiosk-idle';

const TOUCHES = ['pointerdown', 'keydown', 'input'] as const;

/**
 * A survey left half answered on a tablet: after two minutes without a touch it asks whether the person is still answering;
 * thirty seconds later, with no answer, it discards what was answered and opens the survey again, blank. It never moves the
 * survey on nor sends it. Nothing counts until the person first touches the screen: a blank survey has nothing to discard.
 */
export function useKioskIdle(url: string) {
    const lastTouch = useRef<number | null>(null);
    const [asking, setAsking] = useState(false);

    useEffect(() => {
        const touched = () => {
            lastTouch.current = Date.now();
        };
        TOUCHES.forEach((type) => document.addEventListener(type, touched));
        const tick = window.setInterval(() => {
            const last = lastTouch.current;
            const stage = kioskIdleStage(
                last !== null,
                last === null ? 0 : Date.now() - last,
            );
            setAsking(stage === 'asking');
            if (stage === 'discard') {
                lastTouch.current = null;
                reopenKiosk(url);
            }
        }, 1000);

        return () => {
            TOUCHES.forEach((type) =>
                document.removeEventListener(type, touched),
            );
            window.clearInterval(tick);
        };
    }, [url]);

    return {
        asking,
        keepGoing: () => {
            lastTouch.current = Date.now();
            setAsking(false);
        },
    };
}
