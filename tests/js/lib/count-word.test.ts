import { describe, expect, it } from 'vitest';
import { TOOLS } from '@/components/landing/landing-tools';
import { capitalizedCountWord, countWord } from '@/lib/count-word';

describe('countWord', () => {
    it('writes a count in letters, the way the landing says how many tools there are', () => {
        expect(countWord(1)).toBe('una');
        expect(countWord(9)).toBe('nueve');
        expect(countWord(13)).toBe('trece');
        expect(countWord(20)).toBe('veinte');
    });

    it('falls back to the digits past the words it knows', () => {
        expect(countWord(21)).toBe('21');
        expect(countWord(0)).toBe('0');
    });

    it('starts a title with a capital', () => {
        expect(capitalizedCountWord(13)).toBe('Trece');
        expect(capitalizedCountWord(21)).toBe('21');
    });

    it('says thirteen for the tools the landing sells today', () => {
        expect(countWord(TOOLS.length)).toBe('trece');
    });
});
