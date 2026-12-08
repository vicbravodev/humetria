import { describe, expect, it, vi } from 'vitest';
import { retryMark } from '@/lib/attendance/punch-moves';
import type { PunchState } from '@/lib/attendance/punch-state';

const ana = (next: string[]): PunchState => ({
    person: { name: 'Ana López', next },
    marks: null,
    feedback: { kind: 'error', text: 'x', reason: 'outside_zone' },
});

describe('retryMark', () => {
    it('marks again what was tried, carrying what is given for it (the reason of a return)', () => {
        const mark = vi.fn(() => Promise.resolve());
        const setState = vi.fn();

        retryMark(
            {
                state: ana(['start']),
                setState,
                extraFor: (type) =>
                    type === 'start' ? { reason: 'Volví.' } : {},
            },
            'start',
            mark,
        );

        expect(mark).toHaveBeenCalledWith('start', { reason: 'Volví.' });
        expect(setState).not.toHaveBeenCalled();
    });

    it('marks again with nothing more when nothing is given', () => {
        const mark = vi.fn(() => Promise.resolve());

        retryMark({ state: ana(['end']), setState: vi.fn() }, 'end', mark);

        expect(mark).toHaveBeenCalledWith('end', undefined);
    });

    it('says which step goes first, marking nothing, when the one tried does not proceed', () => {
        const mark = vi.fn(() => Promise.resolve());
        const setState = vi.fn();

        retryMark({ state: ana(['start']), setState }, 'end', mark);

        expect(mark).not.toHaveBeenCalled();
        expect(setState).toHaveBeenCalledWith(
            expect.objectContaining({
                feedback: {
                    kind: 'error',
                    text: 'Primero marque su entrada.',
                },
            }),
        );
    });
});
