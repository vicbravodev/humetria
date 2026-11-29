import { describe, expect, it } from 'vitest';
import { GLIDE, SETTLE } from '@/lib/motion';

describe('the named springs', () => {
    it('glides between two places in no more than 350 ms, without bouncing', () => {
        expect(GLIDE).toEqual({ type: 'spring', duration: 0.35, bounce: 0 });
    });

    it('settles a figure overdamped, so it never passes its value', () => {
        expect(SETTLE.damping).toBeGreaterThanOrEqual(
            2 * Math.sqrt(SETTLE.stiffness),
        );
    });
});

describe('the features of Motion', () => {
    it('are the full set, with shared layout, loaded on demand', async () => {
        const { default: features } = await import('@/lib/motion-features');

        expect(features).toHaveProperty('layout');
        expect(features).toHaveProperty('renderer');
    });
});
