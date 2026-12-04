import { describe, expect, it } from 'vitest';
import { stepped } from '@/lib/attendance/kiosk-steps';

const context = {
    person: { name: 'Ana López', marks: [], next: ['start'], agreement: null },
    week: null,
    type: 'start',
};
const dead = { kind: 'refused', reason: 'start_over', body: {} } as const;

describe('stepped: a dead ticket and what was written', () => {
    it('says the reason is kept when the step that died was the objection, the one that carries it', () => {
        expect(stepped('week/dispute', dead, context).view).toEqual({
            step: 'badge',
            again: true,
            kept: true,
        });
    });

    it.each(['mark', 'week', 'week/confirm', 'accept'] as const)(
        'promises nothing of the kind when %s died',
        (path) => {
            expect(stepped(path, dead, context).view).not.toHaveProperty(
                'kept',
            );
        },
    );
});
