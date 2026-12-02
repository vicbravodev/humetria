import { usePage } from '@inertiajs/react';
import { useEffect } from 'react';

/** Shared by the sidebar, the trail and ⌘K, so all of them keep the same count between visits. */
let last: number | null = null;

/**
 * How many WhatsApp conversations wait unread, for the console's menu; null for whoever does not attend them. The count
 * arrives after each page (a deferred prop), but the page says from the start that it will: meanwhile the last count stays,
 * so the entry neither flashes nor jumps.
 */
export function useConversationsUnread(): number | null {
    const { props, deferredProps } = usePage();
    const loaded = props.conversations?.unread;
    const attends =
        loaded !== undefined || deferredProps?.['conversations'] !== undefined;
    const shown = attends ? (loaded ?? last ?? 0) : null;

    useEffect(() => {
        if (loaded !== undefined) {
            last = loaded;
        }
    }, [loaded]);

    return shown;
}
