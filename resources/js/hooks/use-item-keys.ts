import { useState } from 'react';
import {
    fitKeys,
    startKeys,
    withKeyAdded,
    withoutKeyAt,
} from '@/lib/surveys/item-keys';

/**
 * Stable keys for the `length` items of a list being edited, whose texts may repeat: taking one away or adding one keeps
 * the keys of the rest. A list changed from outside (discarding the changes) is fitted to its length with new keys.
 */
export function useItemKeys(length: number) {
    const [state, setState] = useState(() => startKeys(length));

    return {
        keys: fitKeys(state, length).keys,
        removeAt: (index: number) =>
            setState(withoutKeyAt(state, length, index)),
        add: () => setState(withKeyAdded(state, length)),
    };
}
