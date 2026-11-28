import { describe, expect, it } from 'vite-plus/test';

import {
    PRIVACY_TABS,
    daysLeft,
    deliveryNote,
    dueBadge,
    privacyQuery,
    urgentFollowUp,
    urgentNotice,
} from '@/lib/recruitment/privacy';

describe('the clock of an ARCO request', () => {
    it('counts the natural days left, in calendar dates', () => {
        expect(daysLeft('2026-12-01', '2026-11-27')).toBe(4);
        expect(daysLeft('2026-11-27', '2026-11-27')).toBe(0);
        expect(daysLeft('2026-11-25', '2026-11-27')).toBe(-2);
        // Across a change of month and year.
        expect(daysLeft('2027-01-02', '2026-12-30')).toBe(3);
    });

    it('writes the clock out, in warning from 5 days and in alarm once overdue', () => {
        expect(dueBadge('2026-12-15', '2026-11-27')).toEqual({
            label: 'Faltan 18 días',
            variant: 'secondary',
        });
        expect(dueBadge('2026-12-03', '2026-11-27')).toEqual({
            label: 'Faltan 6 días',
            variant: 'secondary',
        });
        expect(dueBadge('2026-12-02', '2026-11-27')).toEqual({
            label: 'Faltan 5 días',
            variant: 'warning',
        });
        expect(dueBadge('2026-11-28', '2026-11-27')).toEqual({
            label: 'Falta 1 día',
            variant: 'warning',
        });
        expect(dueBadge('2026-11-27', '2026-11-27')).toEqual({
            label: 'Vence hoy',
            variant: 'warning',
        });
        expect(dueBadge('2026-11-26', '2026-11-27')).toEqual({
            label: 'Venció hace 1 día',
            variant: 'destructive',
        });
        expect(dueBadge('2026-11-20', '2026-11-27')).toEqual({
            label: 'Venció hace 7 días',
            variant: 'destructive',
        });
    });
});

describe('the notice of the request due first', () => {
    const row = {
        who: 'Itzel Garza Ochoa',
        kind: 'Acceso a sus datos',
        dueOn: '2026-12-01',
    };

    it('names the request and its days left when 5 or fewer remain', () => {
        expect(urgentNotice(row, '2026-11-27')).toBe(
            'La solicitud de acceso a sus datos de Itzel Garza Ochoa vence en 4 días.',
        );
        expect(
            urgentNotice({ ...row, dueOn: '2026-11-28' }, '2026-11-27'),
        ).toBe(
            'La solicitud de acceso a sus datos de Itzel Garza Ochoa vence mañana.',
        );
        expect(
            urgentNotice({ ...row, dueOn: '2026-11-27' }, '2026-11-27'),
        ).toBe(
            'La solicitud de acceso a sus datos de Itzel Garza Ochoa vence hoy.',
        );
        expect(
            urgentNotice({ ...row, dueOn: '2026-11-25' }, '2026-11-27'),
        ).toBe(
            'La solicitud de acceso a sus datos de Itzel Garza Ochoa venció hace 2 días.',
        );
    });

    it('says nothing with more than 5 days left or no request', () => {
        expect(
            urgentNotice({ ...row, dueOn: '2026-12-03' }, '2026-11-27'),
        ).toBeNull();
        expect(urgentNotice(undefined, '2026-11-27')).toBeNull();
    });
});

describe('what the notice of the request due first offers', () => {
    it('answers a request not answered yet', () => {
        expect(urgentFollowUp({ answeredOn: null })).toBe('answer');
    });

    it('follows up an answer that has not reached the person: never answers it again', () => {
        expect(urgentFollowUp({ answeredOn: '27 nov' })).toBe('deliver');
    });
});

describe('privacyQuery', () => {
    it('leaves out the default tab and an empty search', () => {
        expect(privacyQuery({ q: '', tab: 'open' })).toEqual({});
        expect(privacyQuery({ q: 'Itzel', tab: 'blocked' })).toEqual({
            q: 'Itzel',
            tab: 'blocked',
        });
    });

    it('has a tab per view, the open requests first and asking for action', () => {
        expect(PRIVACY_TABS.map(({ tab, label }) => [tab, label])).toEqual([
            ['open', 'Solicitudes'],
            ['answered', 'Atendidas'],
            ['blocked', 'Bloqueados'],
        ]);
        expect(PRIVACY_TABS[0]?.needsAction).toBe(true);
    });
});

describe('where an answer stands', () => {
    const row = {
        answeredOn: '27 nov',
        delivered: false,
        deliveryFailed: false,
        noEmail: false,
    };

    it('keeps the clock while the answer has not reached the person, and says why', () => {
        expect(deliveryNote({ ...row, answeredOn: null })).toBeNull();
        expect(deliveryNote(row)).toBe(
            'Respondida el 27 nov; el correo está por salir',
        );
        expect(deliveryNote({ ...row, deliveryFailed: true })).toBe(
            'Respondida el 27 nov; el correo no salió',
        );
        expect(deliveryNote({ ...row, noEmail: true })).toBe(
            'Respondida el 27 nov; sin correo: registra cómo se la entregaste',
        );
    });

    it('says nothing once it reached the person', () => {
        expect(
            deliveryNote({ ...row, delivered: true, deliveryFailed: true }),
        ).toBeNull();
    });
});
