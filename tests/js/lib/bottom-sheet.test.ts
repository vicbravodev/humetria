import { describe, expect, it } from 'vite-plus/test';

import { dismissesSheet } from '@/lib/bottom-sheet';

describe('dismissesSheet', () => {
    it('closes a sheet pulled down a quarter of its height, or 120 px if that comes first', () => {
        expect(dismissesSheet({ offset: 100, velocity: 0 }, 400)).toBe(true);
        expect(dismissesSheet({ offset: 99, velocity: 0 }, 400)).toBe(false);
        expect(dismissesSheet({ offset: 120, velocity: 0 }, 800)).toBe(true);
        expect(dismissesSheet({ offset: 119, velocity: 0 }, 800)).toBe(false);
    });

    it('closes a short flick down, never one up', () => {
        expect(dismissesSheet({ offset: 20, velocity: 500 }, 800)).toBe(true);
        expect(dismissesSheet({ offset: 20, velocity: 499 }, 800)).toBe(false);
        expect(dismissesSheet({ offset: -20, velocity: 900 }, 800)).toBe(false);
    });
});
