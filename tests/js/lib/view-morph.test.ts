import { describe, expect, it, vi } from 'vite-plus/test';

import { morphInto } from '@/lib/view-morph';

function page(withTransitions: boolean) {
    let finish: () => void = () => {};
    const finished = new Promise<void>((resolve) => {
        finish = resolve;
    });
    const dataset: Record<string, string> = {};
    const startViewTransition = vi.fn((update: () => void) => {
        update();

        return { finished };
    });

    return {
        doc: {
            documentElement: { dataset },
            ...(withTransitions ? { startViewTransition } : {}),
        },
        dataset,
        startViewTransition,
        finish: () => finish(),
    };
}

describe('morphInto', () => {
    it('turns the button into what it opens in one view transition, marking the page while it runs', async () => {
        const { doc, dataset, startViewTransition, finish } = page(true);
        const update = vi.fn();

        morphInto(update, { doc, still: false });

        expect(startViewTransition).toHaveBeenCalledOnce();
        expect(update).toHaveBeenCalledOnce();
        expect(dataset['morph']).toBe('');

        finish();
        await Promise.resolve();
        await Promise.resolve();

        expect(dataset['morph']).toBeUndefined();
    });

    it('just opens it without the API, or with reduced motion', () => {
        const cases: [boolean, boolean][] = [
            [false, false],
            [true, true],
        ];

        for (const [transitions, still] of cases) {
            const { doc, dataset, startViewTransition } = page(transitions);
            const update = vi.fn();

            morphInto(update, { doc, still });

            expect(update).toHaveBeenCalledOnce();
            expect(startViewTransition).not.toHaveBeenCalled();
            expect(dataset['morph']).toBeUndefined();
        }
    });
});
