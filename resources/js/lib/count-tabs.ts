type Splittable = {
    count?: number | undefined;
    active: boolean;
    needsAction?: boolean | undefined;
};

/**
 * The tabs of a list by what asks for action: those first (order kept inside each group), and a view that holds none
 * left out of the row, into `hidden` ("Otros filtros"). The open view always stays in the row.
 */
export function splitByAction<T extends Splittable>(
    tabs: T[],
): { shown: T[]; hidden: T[] } {
    const empty = (tab: T): boolean => tab.count === 0 && !tab.active;
    const kept = tabs.filter((tab) => !empty(tab));

    return {
        shown: [
            ...kept.filter((tab) => tab.needsAction === true),
            ...kept.filter((tab) => tab.needsAction !== true),
        ],
        hidden: tabs.filter(empty),
    };
}

/**
 * The view a key moves to in a row of views among `count`, from `index` (WAI-ARIA tabs): the arrows go along the row and
 * wrap around, Home and End to its ends. Any other key, the vertical arrows included, is left to the page (null).
 */
export function tabAfterKey(
    key: string,
    index: number,
    count: number,
): number | null {
    switch (key) {
        case 'ArrowRight':
            return (index + 1) % count;
        case 'ArrowLeft':
            return (index - 1 + count) % count;
        case 'Home':
            return 0;
        case 'End':
            return count - 1;
        default:
            return null;
    }
}
