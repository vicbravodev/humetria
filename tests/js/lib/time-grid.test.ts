import { describe, expect, it } from 'vite-plus/test';

import {
    hourGroups,
    minuteGroups,
    nudgeMinute,
    pickHour,
    pickMinute,
} from '@/lib/time-grid';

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

describe('the name of a choice for a screen reader', () => {
    it('says an hour with its part of the day, and minutes as minutes', () => {
        const names = hourGroups.flatMap((group) =>
            group.choices.map((choice) => choice.name),
        );

        expect(names[0]).toBe('00 horas, 12 de la noche');
        expect(names[12]).toBe('12 horas, 12 del mediodía');
        expect(names[18]).toBe('18 horas, 6 de la tarde');
        expect(minuteGroups[0]?.choices[1]?.name).toBe('05 minutos');
    });
});
