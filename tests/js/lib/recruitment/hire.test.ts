import { describe, expect, it } from 'vite-plus/test';

import { hireBlocked, hireDescription } from '@/lib/recruitment/hire';

const FULL = { used: 2, amount: 2, remaining: 0, over: false };

describe('hireBlocked', () => {
    it('stops a hire only when the plan has no seat left', () => {
        expect(hireBlocked({ internal: false, limit: FULL })).toBe(true);
        expect(
            hireBlocked({
                internal: false,
                limit: { ...FULL, used: 1, remaining: 1 },
            }),
        ).toBe(false);
        expect(hireBlocked({ internal: false, limit: null })).toBe(false);
    });

    it('never stops a move: it takes no seat', () => {
        expect(hireBlocked({ internal: true, limit: FULL })).toBe(false);
    });
});

describe('hireDescription', () => {
    it('says what really follows: an alta with its invitation, or the change of position', () => {
        expect(hireDescription(false)).toContain('se da de alta como empleado');
        expect(hireDescription(false)).toContain('invitación al portal');
        expect(hireDescription(true)).toMatch(
            /^Se registra el cambio de puesto/,
        );
        expect(hireDescription(true)).toContain('no se da de alta otra vez');
    });
});
