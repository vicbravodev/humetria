import { describe, expect, it, vi } from 'vitest';
import {
    UNDO_DURATION,
    flashToastOptions,
    refused,
    closeOnAccept,
} from '@/lib/flash-toast';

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

describe('refused', () => {
    it('tells a form the server refused what it sent with a reason in an error notice: it stays open to fix it', () => {
        expect(
            refused({
                toast: {
                    type: 'error',
                    message:
                        'No puedes resolver ni corregir tu propio registro de asistencia.',
                },
            }),
        ).toBe(true);
    });

    it('lets a form close on any other answer', () => {
        expect(refused({ toast: { type: 'success', message: 'Hecho.' } })).toBe(
            false,
        );
        expect(refused({})).toBe(false);
        expect(refused(undefined)).toBe(false);
    });
});

describe('closeOnAccept', () => {
    it('closes a form the server accepted and does what follows, and keeps open one it refused', () => {
        const openChange = vi.fn();
        const then = vi.fn();

        closeOnAccept(
            { toast: { type: 'success', message: 'Hecho.' } },
            openChange,
            then,
        );
        closeOnAccept(
            { toast: { type: 'error', message: 'No.' } },
            openChange,
            then,
        );

        expect(openChange).toHaveBeenCalledExactlyOnceWith(false);
        expect(then).toHaveBeenCalledTimes(1);
    });
});
