import { afterEach, describe, expect, it, vi } from 'vite-plus/test';
import {
    askBrowserNotices,
    browserNoticesBlocked,
    noticeRaised,
} from '@/lib/conversations';

/** A browser whose Notification API stands at `permission`, answering `answer` when asked. */
function browserWith(
    permission: NotificationPermission,
    answer: NotificationPermission = permission,
) {
    const requestPermission = vi.fn(async () => answer);
    vi.stubGlobal('window', { Notification: {} });
    vi.stubGlobal('Notification', { permission, requestPermission });

    return requestPermission;
}

afterEach(() => {
    vi.unstubAllGlobals();
});

describe('noticeRaised', () => {
    it('tells the browser only when the unread count goes up, and the person wants it', () => {
        expect(noticeRaised(1, 2, true)).toBe(true);
        expect(noticeRaised(0, 1, true)).toBe(true);
        expect(noticeRaised(2, 2, true)).toBe(false);
        expect(noticeRaised(2, 1, true)).toBe(false);
        expect(noticeRaised(1, 2, false)).toBe(false);
    });

    it('tells nothing of the first count the console reads: nothing rose yet', () => {
        expect(noticeRaised(null, 3, true)).toBe(false);
    });
});

describe('browserNoticesBlocked', () => {
    it('is blocked without the Notification API, or once the person refused it', () => {
        expect(browserNoticesBlocked()).toBe(true);

        browserWith('denied');
        expect(browserNoticesBlocked()).toBe(true);
    });

    it('is not blocked while it may still be asked, or once allowed', () => {
        browserWith('default');
        expect(browserNoticesBlocked()).toBe(false);

        browserWith('granted');
        expect(browserNoticesBlocked()).toBe(false);
    });
});

describe('askBrowserNotices', () => {
    it('cannot without the Notification API', async () => {
        expect(await askBrowserNotices()).toBe(false);
    });

    it('asks the browser the first time, and says what the person chose', async () => {
        const ask = browserWith('default', 'granted');
        expect(await askBrowserNotices()).toBe(true);
        expect(ask).toHaveBeenCalledOnce();

        browserWith('default', 'denied');
        expect(await askBrowserNotices()).toBe(false);
    });

    it('asks nothing once the person already chose', async () => {
        const granted = browserWith('granted');
        expect(await askBrowserNotices()).toBe(true);

        const denied = browserWith('denied');
        expect(await askBrowserNotices()).toBe(false);
        expect(granted).not.toHaveBeenCalled();
        expect(denied).not.toHaveBeenCalled();
    });
});
