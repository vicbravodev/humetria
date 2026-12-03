import { router, usePoll } from '@inertiajs/react';
import { useEffect } from 'react';
import { OPEN_PROPS } from '@/lib/conversations';
import { read } from '@/routes/conversations';

/**
 * While a conversation is open: it is asked for again every 4 s (new messages, how far each went, the window), and whatever
 * the person wrote is read when the screen is in view, now or once it comes back to view, so nobody is told of a message
 * someone is already looking at. A screen in a tab out of view reads nothing.
 */
export function useConversationRefresh(id: string, unread: number): void {
    usePoll(4000, { only: OPEN_PROPS });

    useEffect(() => {
        if (unread === 0) {
            return;
        }

        const readInView = () => {
            if (document.visibilityState === 'visible') {
                router.post(
                    read.url(id),
                    {},
                    {
                        only: OPEN_PROPS,
                        preserveScroll: true,
                        preserveState: true,
                        // Beside a send, never instead of it: a sync visit would cancel a reply or an upload on its way.
                        async: true,
                    },
                );
            }
        };

        readInView();
        document.addEventListener('visibilitychange', readInView);

        return () =>
            document.removeEventListener('visibilitychange', readInView);
    }, [id, unread]);
}
