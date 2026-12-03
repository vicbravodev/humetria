import { router, usePage, usePoll } from '@inertiajs/react';
import { useEffect } from 'react';
import { noticeRaised } from '@/lib/conversations';
import { index } from '@/routes/conversations';

/** The title of the browser's notice: never the company nor the message. */
export const NOTICE_TITLE = 'Mensaje nuevo en Conversaciones';

/** Kept between pages: the count the console last read, and whether the person wants the browser to tell them. */
let seen: number | null = null;
let wanted = false;

function tell(): void {
    if (Notification.permission !== 'granted') {
        return;
    }

    // One tag: several tabs of the console show one notice, not one each.
    const notice = new Notification(NOTICE_TITLE, {
        tag: 'humetria-conversations',
    });
    notice.onclick = () => {
        window.focus();
        router.visit(index.url());
        notice.close();
    };
}

/**
 * While the console is open (also in a tab out of view), it asks every 30 s for the menu's count and whether to tell it; once
 * the count goes up, the browser says so if the person wants it and allowed it. Only for whoever attends conversations.
 */
export function useConversationNotices(unread: number): void {
    const notices = usePage().props.conversationNotices;

    usePoll(
        30_000,
        { only: ['conversations', 'conversationNotices'] },
        { keepAlive: true },
    );

    useEffect(() => {
        if (notices !== undefined) {
            wanted = notices.browser;
        }
    }, [notices]);

    useEffect(() => {
        if (
            noticeRaised(seen, unread, wanted) &&
            typeof Notification !== 'undefined'
        ) {
            tell();
        }

        seen = unread;
    }, [unread]);
}
