import { describe, expect, it } from 'vite-plus/test';

import {
    maskTimeText,
    parseTimeText,
    sayTime,
    stepTime,
} from '@/lib/time-text';

describe('parseTimeText', () => {
    it.each([
        ['07:30', '07:30'],
        ['7:30', '07:30'],
        ['7.30', '07:30'],
        ['7', '07:00'],
        ['07', '07:00'],
        ['730', '07:30'],
        ['0730', '07:30'],
        ['1905', '19:05'],
        ['0:00', '00:00'],
        ['23:59', '23:59'],
        ['7 pm', '19:00'],
        ['7:30pm', '19:30'],
        ['7:30 p. m.', '19:30'],
        ['12 am', '00:00'],
        ['12:15 pm', '12:15'],
        ['9 a.m.', '09:00'],
        ['  08 : 15  ', '08:15'],
    ])('reads %j as %s', (text, value) => {
        expect(parseTimeText(text)).toEqual({ kind: 'ok', value });
    });

    it('reads an empty text as empty', () => {
        expect(parseTimeText('  ')).toEqual({ kind: 'empty' });
    });

    it.each(['24:00', '7:60', '13 pm', '0 am', 'mediodía', '12345', ':30'])(
        'reads %j as no time',
        (text) => {
            expect(parseTimeText(text)).toEqual({ kind: 'invalid' });
        },
    );
});

describe('maskTimeText', () => {
    it('writes four digits, typed or pasted, as a time', () => {
        expect(maskTimeText('0730')).toBe('07:30');
        expect(maskTimeText('1905')).toBe('19:05');
    });

    it('leaves a colon typed by hand, words and deletions as they were typed', () => {
        expect(maskTimeText('19')).toBe('19');
        expect(maskTimeText('19:')).toBe('19:');
        expect(maskTimeText('07')).toBe('07');
        expect(maskTimeText('7 p')).toBe('7 p');
    });
});

describe('stepTime', () => {
    it('moves a time by minutes, wrapping around midnight', () => {
        expect(stepTime('07:30', 15)).toBe('07:45');
        expect(stepTime('23:50', 15)).toBe('00:05');
        expect(stepTime('00:05', -15)).toBe('23:50');
    });

    it('starts an empty or broken time at 08:00', () => {
        expect(stepTime('', 15)).toBe('08:00');
        expect(stepTime('25:00', -15)).toBe('08:00');
    });
});

describe('sayTime', () => {
    it.each([
        ['00:00', '12:00 de la noche'],
        ['00:59', '12:59 de la noche'],
        ['01:00', '1:00 de la madrugada'],
        ['05:59', '5:59 de la madrugada'],
        ['06:58', '6:58 de la mañana'],
        ['11:59', '11:59 de la mañana'],
        ['12:00', '12:00 del mediodía'],
        ['12:58', '12:58 del mediodía'],
        ['13:00', '1:00 de la tarde'],
        ['18:58', '6:58 de la tarde'],
        ['19:59', '7:59 de la tarde'],
        ['20:00', '8:00 de la noche'],
        ['23:59', '11:59 de la noche'],
    ])('says %s as %s', (value, said) => {
        expect(sayTime(value)).toBe(said);
    });

    it.each(['', '7:30', '24:00', '12:60'])(
        'says nothing of %j, which is no HH:mm',
        (value) => {
            expect(sayTime(value)).toBeUndefined();
        },
    );
});
