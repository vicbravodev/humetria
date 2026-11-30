/** The one thing a tablet keeps: whether it shows light or dark. Nothing of a person nor of a company. */
const KEPT = new Set(['appearance']);

/** Removes every key of `storage` but the kept ones. */
function forgetAllBut(storage: Storage): void {
    const keys = Array.from({ length: storage.length }, (_, index) =>
        storage.key(index),
    );
    keys.forEach((key) => {
        if (key !== null && !KEPT.has(key)) {
            storage.removeItem(key);
        }
    });
}

/**
 * When a device becomes a tablet in modo tableta, what the panel left in its browser (Humi's suggestions, the first-steps
 * tour, keyed by the person and the company) goes: the confirmation promised nothing stays.
 */
export function forgetPanelStorage(local: Storage, session: Storage): void {
    forgetAllBut(local);
    forgetAllBut(session);
}
