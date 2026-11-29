import { useState } from 'react';

type Direction = 'forward' | 'back';

/**
 * The survey slides to the side between screens only after a press: «Siguiente» (or «Omitir pregunta») brings the next
 * screen in from the right, «Anterior» the previous one from the left. `key` remounts the screen on each press, `enter`
 * is its `data-step-enter` (app.css); on arriving or resuming there is none, so nothing moves on its own.
 */
export function useStepSlide() {
    const [move, setMove] = useState<{
        count: number;
        direction: Direction;
    } | null>(null);
    const press = (direction: Direction) => (go: () => void) => (): void => {
        setMove((last) => ({ count: (last?.count ?? 0) + 1, direction }));
        go();
    };

    return {
        key: move?.count ?? 0,
        enter: move?.direction,
        forward: press('forward'),
        back: press('back'),
    };
}
