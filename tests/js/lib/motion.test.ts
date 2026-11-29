import { describe, expect, it } from 'vitest';
import { COUNT, countFrom, GLIDE } from '@/lib/motion';

describe('the named spring', () => {
    it('glides between two places in no more than 350 ms, without bouncing', () => {
        expect(GLIDE).toEqual({ type: 'spring', duration: 0.35, bounce: 0 });
    });
});

describe('a figure that counts', () => {
    it('travels in 600 ms at most, on the ease-out of the theme', () => {
        expect(COUNT).toEqual({ duration: 0.6, ease: [0.23, 1, 0.32, 1] });
    });

    it('goes on from the figure it showed, when its value changes', () => {
        expect(countFrom(1200, 1500)).toBe(1200);
        expect(countFrom(80, 0)).toBe(80);
    });

    it('opens from most of its value, never from a zero that says nothing', () => {
        expect(countFrom(null, 50)).toBe(35);
        expect(countFrom(null, -1000)).toBe(-700);
        expect(countFrom(null, 0)).toBe(0);
    });
});

describe('the features of Motion', () => {
    it('are the full set, with shared layout, loaded on demand', async () => {
        const { default: features } = await import('@/lib/motion-features');

        expect(features).toHaveProperty('layout');
        expect(features).toHaveProperty('renderer');
    });
});
