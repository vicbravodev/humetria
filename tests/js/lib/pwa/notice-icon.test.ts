import { describe, expect, it } from 'vitest';
import { noticeIcon } from '@/lib/pwa/sw-rules';

describe('noticeIcon', () => {
    it("puts on a notice the icon the kept shell names: the company's own when it gave one", () => {
        expect(
            noticeIcon(
                '<html><head><meta charset="utf-8"><meta name="notice-icon" content="/storage/icons/t/a/any-192.png"></head></html>',
            ),
        ).toBe('/storage/icons/t/a/any-192.png');
    });

    it("falls back to Humetría's icon when no shell was kept, or it names none: a push always shows", () => {
        expect(noticeIcon(undefined)).toBe('/app-icon-192.png');
        expect(noticeIcon('<html><head></head></html>')).toBe(
            '/app-icon-192.png',
        );
        expect(noticeIcon('<meta name="theme-color" content="#fff">')).toBe(
            '/app-icon-192.png',
        );
        expect(noticeIcon('<meta name="notice-icon">')).toBe(
            '/app-icon-192.png',
        );
    });
});
