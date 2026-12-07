import { router } from '@inertiajs/react';
import { useState } from 'react';
import { useWhenBack } from '@/hooks/use-when-back';

/**
 * Asks the page of Marcar again for its person and their day (`person`, `today`), so the step drawn is the server's of now
 * (spec 4). Nothing is asked without a network.
 */
export function refreshPerson(): Promise<void> {
    return new Promise((resolve) => {
        if (!navigator.onLine) {
            resolve();

            return;
        }

        router.reload({ only: ['person', 'today'], onFinish: () => resolve() });
    });
}

/**
 * Marcar follows its page's person: asked again when the app comes back to the front or the network comes back, and each new
 * one the page brings is handed to `follow` (the screen keeps what it says of the last mark).
 */
export function useFreshPerson<T>(
    person: T,
    follow: (person: T) => void,
): void {
    const [shown, setShown] = useState(person);

    if (person !== shown) {
        setShown(person);
        follow(person);
    }

    useWhenBack(refreshPerson);
}
