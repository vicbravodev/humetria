import { usePage } from '@inertiajs/react';

/**
 * Whether a request of the queue was chosen (the address names it) and the server sent it. Below 1240 px the list is the
 * page and a chosen request takes its place; from 1240 px on, both are always in view, side by side.
 */
export function useChosenRequest(sent: boolean): boolean {
    const { url } = usePage();

    return sent && new URLSearchParams(url.split('?')[1] ?? '').has('request');
}
