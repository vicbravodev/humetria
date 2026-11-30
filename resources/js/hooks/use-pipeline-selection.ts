import { useState } from 'react';

/**
 * The applications chosen on the board, by id, for the bulk bar. Each answer of the server (a move, a rejection, another
 * view or search) brings new lanes and drops the choice: the cards chosen may be elsewhere by then.
 */
export function usePipelineSelection(lanes: unknown) {
    const [chosen, setChosen] = useState<string[]>([]);
    const [seen, setSeen] = useState(lanes);

    if (seen !== lanes) {
        setSeen(lanes);
        setChosen([]);
    }

    return {
        chosen,
        toggle: (id: string, on: boolean) =>
            setChosen((previous) => [
                ...previous.filter((other) => other !== id),
                ...(on ? [id] : []),
            ]),
        clear: () => setChosen([]),
    };
}
