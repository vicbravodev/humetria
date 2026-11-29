import { describe, expect, it, vi } from 'vitest';
import { UNDO_DURATION, flashToastOptions } from '@/lib/flash-toast';

describe('flashToastOptions', () => {
    it('leaves a notice without undo as sonner shows it by default', () => {
        expect(
            flashToastOptions(
                { type: 'success', message: 'Guardado.' },
                vi.fn(),
            ),
        ).toBeUndefined();
    });

    it('gives a reversible notice its «Deshacer» and the time to reach it', () => {
        const undo = vi.fn();
        const options = flashToastOptions(
            {
                type: 'info',
                message: 'Borrador descartado.',
                undo: '/admin/acme/restore',
            },
            undo,
        );

        expect(options?.duration).toBe(UNDO_DURATION);
        expect(UNDO_DURATION).toBe(8000);
        expect(options?.action.label).toBe('Deshacer');

        options?.action.onClick();

        expect(undo).toHaveBeenCalledWith('/admin/acme/restore');
    });
});
