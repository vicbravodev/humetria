/**
 * The keys of the items of a list being edited (options, statements), which may repeat their text: each item keeps its
 * key while others come and go, so a field never takes the place of another.
 */

/** The keys without the one at `index`. */
export function withoutKeyAt(keys: readonly string[], index: number): string[] {
    return keys.filter((_, at) => at !== index);
}

/** The keys for a list of `length` items: the ones it has, cut or made longer with `make`. */
export function fitKeys(
    keys: readonly string[],
    length: number,
    make: () => string,
): string[] {
    return Array.from({ length }, (_, at) => keys[at] ?? make());
}
