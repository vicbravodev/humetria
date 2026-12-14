import { describe, expect, it } from 'vite-plus/test';

import { invitationLine, problemOf } from '@/lib/organization/signup-form';

describe('invitationLine', () => {
    it('promises WhatsApp to the mobile when the company invites that way', () => {
        expect(
            invitationLine({
                whatsApp: true,
                mobile: '+528112345678',
                email: 'mariana@correo.com',
            }),
        ).toBe(
            'Cuando aprueben su alta le llegará la invitación por WhatsApp al 81 1234 5678.',
        );
    });

    it('promises the email when there is no mobile or no WhatsApp', () => {
        expect(
            invitationLine({
                whatsApp: true,
                mobile: '',
                email: 'mariana@correo.com',
            }),
        ).toBe(
            'Cuando aprueben su alta le llegará la invitación por correo a mariana@correo.com.',
        );
        expect(
            invitationLine({
                whatsApp: false,
                mobile: '+528112345678',
                email: 'mariana@correo.com',
            }),
        ).toBe(
            'Cuando aprueben su alta le llegará la invitación por correo a mariana@correo.com.',
        );
    });
});

describe('problemOf', () => {
    it('names why a request did not arrive from the status of the answer', () => {
        expect(problemOf(404)).toBe('closed');
        expect(problemOf(410)).toBe('closed');
        expect(problemOf(409)).toBe('paused');
        expect(problemOf(429)).toBe('busy');
        expect(problemOf(500)).toBe('offline');
    });
});
