import { describe, expect, it, vi } from 'vite-plus/test';

import { openerOf, originShift, shiftFromOpener } from '@/lib/dialog-origin';

const viewport = { width: 1000, height: 800 };
const box = (left: number, top: number) => ({
    left,
    top,
    width: 100,
    height: 40,
});

describe('originShift', () => {
    it('starts 10 px toward the button that opened it, from the center', () => {
        // The button's center is at (950, 400): straight to the right of the viewport's center.
        expect(originShift(box(900, 380), viewport)).toEqual({ x: 10, y: 0 });
        // Down and to the left, along the diagonal: still 10 px in all.
        const shift = originShift(box(-50 - 300, 380 + 300), {
            width: 1000,
            height: 800,
        });
        expect(Math.hypot(shift.x, shift.y)).toBeCloseTo(10);
        expect(shift.x).toBeLessThan(0);
        expect(shift.y).toBeGreaterThan(0);
    });

    it('has no direction without a button, or with one at the very center', () => {
        expect(originShift(null, viewport)).toEqual({ x: 0, y: 0 });
        expect(originShift(box(450, 380), viewport)).toEqual({ x: 0, y: 0 });
    });
});

describe('openerOf', () => {
    it('is the focused button, or the button of the menu whose item was chosen', () => {
        const element = (menu: { id: string } | null) => ({
            closest: () => menu,
        });
        const button = element(null);
        const menuButton = element(null);
        const item = element({ id: 'menu-1' });
        const doc = {
            body: element(null),
            querySelector: vi.fn(() => menuButton),
        };

        expect(openerOf(button, doc)).toBe(button);
        expect(openerOf(item, doc)).toBe(menuButton);
        expect(doc.querySelector).toHaveBeenCalledWith(
            '[aria-controls="menu-1"]',
        );
    });

    it('is nobody when the focus rests on the page', () => {
        const body: { closest: () => { id: string } | null } = {
            closest: () => null,
        };
        const doc = { body, querySelector: () => null };

        expect(openerOf(body, doc)).toBeNull();
        expect(openerOf(null, doc)).toBeNull();
    });
});

describe('shiftFromOpener', () => {
    it('writes the shift as the start and the end of the enter and exit of the dialog', () => {
        const setProperty = vi.fn();

        shiftFromOpener({ style: { setProperty } }, { x: 10, y: -3 });

        expect(setProperty.mock.calls).toEqual([
            ['--tw-enter-translate-x', '10px'],
            ['--tw-enter-translate-y', '-3px'],
            ['--tw-exit-translate-x', '10px'],
            ['--tw-exit-translate-y', '-3px'],
        ]);
    });

    it('leaves the dialog alone without a direction, or as it unmounts', () => {
        const setProperty = vi.fn();

        shiftFromOpener({ style: { setProperty } }, { x: 0, y: 0 });
        shiftFromOpener(null, { x: 10, y: 0 });

        expect(setProperty).not.toHaveBeenCalled();
    });
});
