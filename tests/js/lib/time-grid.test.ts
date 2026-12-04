import { describe, expect, it } from 'vite-plus/test';

import { nudgeMinute, pickHour, pickMinute } from '@/lib/time-grid';

describe('pickHour', () => {
    it('keeps the minutes the field had', () => {
        expect(pickHour('06:58', 18)).toBe('18:58');
    });

    it('starts on the hour when the field held no time', () => {
        expect(pickHour('', 0)).toBe('00:00');
    });
});

describe('pickMinute', () => {
    it('keeps the hour', () => {
        expect(pickMinute('18:00', 55)).toBe('18:55');
    });

    it('waits for an hour: without one the field stays empty', () => {
        expect(pickMinute('', 55)).toBe('');
    });
});

describe('nudgeMinute', () => {
    it.each([
        ['18:55', 1, '18:56'],
        ['18:59', 1, '18:00'],
        ['18:00', -1, '18:59'],
    ])('moves %s by %d inside its hour to %s', (value, by, moved) => {
        expect(nudgeMinute(value, by)).toBe(moved);
    });

    it('waits for an hour too', () => {
        expect(nudgeMinute('', 1)).toBe('');
    });
});
