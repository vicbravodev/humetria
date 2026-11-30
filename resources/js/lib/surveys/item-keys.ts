/**
 * The keys of the items of a list being edited (options, statements), which may repeat their text: each item keeps its
 * key while others come and go, so a field never takes the place of another. `next` only grows: a key is never made
 * twice, also when the list is made longer from outside (discarding the changes).
 */
export type ItemKeys = { keys: string[]; next: number };

export function startKeys(length: number): ItemKeys {
    return fitKeys({ keys: [], next: 0 }, length);
}

/** The keys for a list of `length` items: the ones it has, cut or made longer with keys never used. */
export function fitKeys(state: ItemKeys, length: number): ItemKeys {
    const keys = state.keys.slice(0, length);
    let next = state.next;
    while (keys.length < length) {
        keys.push(`k${next++}`);
    }

    return { keys, next };
}

/** The keys of a list of `length` items without the one at `index`. */
export function withoutKeyAt(
    state: ItemKeys,
    length: number,
    index: number,
): ItemKeys {
    const fitted = fitKeys(state, length);

    return { ...fitted, keys: fitted.keys.filter((_, at) => at !== index) };
}

/** The keys of a list of `length` items with one more at the end. */
export function withKeyAdded(state: ItemKeys, length: number): ItemKeys {
    return fitKeys(state, length + 1);
}
