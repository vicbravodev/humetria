import { useState } from 'react';
import { fitKeys, withoutKeyAt } from '@/lib/surveys/item-keys';

function counter(prefix: string): () => string {
    let made = 0;

    return () => `${prefix}${made++}`;
}

/**
 * Stable keys for the `length` items of a list being edited, whose texts may repeat: taking one away or adding one keeps
 * the keys of the rest. A list changed from outside (discarding the changes) is fitted to its length.
 */
export function useItemKeys(length: number) {
    const [keys, setKeys] = useState<string[]>(() =>
        fitKeys([], length, counter('k')),
    );
    const [added, setAdded] = useState(0);
    const shown = fitKeys(keys, length, counter(`x${added}-`));

    return {
        keys: shown,
        removeAt: (index: number) => setKeys(withoutKeyAt(shown, index)),
        add: () => {
            setKeys([...shown, `n${added}`]);
            setAdded(added + 1);
        },
    };
}
