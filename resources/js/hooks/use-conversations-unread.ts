import { usePage } from '@inertiajs/react';
import { useEffect } from 'react';
import { menuUnread } from '@/lib/conversations';

/** Shared by the sidebar, the trail and ⌘K, so all of them keep the same count between visits. */
let last: number | null = null;

/**
 * How many WhatsApp conversations wait unread, for the console's menu; null for no entry (whoever does not attend them, or
 * WhatsApp off with nothing ever held). The count arrives after each page (a deferred prop): meanwhile the last count stays, so
 * the entry neither flashes nor jumps; while WhatsApp is off it is not promised before its count.
 */
export function useConversationsUnread(): number | null {
    const { props, deferredProps } = usePage();
    const loaded = props.conversations;

    useEffect(() => {
        if (loaded !== undefined) {
            last = loaded?.unread ?? null;
        }
    }, [loaded]);

    return menuUnread({
        loaded,
        promised: deferredProps?.['conversations'] !== undefined,
        history: deferredProps?.['conversations-history'] !== undefined,
        last,
    });
}
