import { describe, expect, it } from 'vite-plus/test';

import {
    bulkLimit,
    contactLine,
    noticeText,
    requestsQuery,
    sentLabel,
    sentPhrase,
    tabCountLine,
} from '@/lib/organization/signup-requests';

// 12 dic 2026, 10:00 in Mexico City (UTC-6).
const NOW = new Date('2026-12-12T16:00:00Z');

describe('sentLabel', () => {
    it('says today and the hour in the company time, not in the browser time', () => {
        expect(sentLabel('2026-12-12T15:12:00+00:00', NOW)).toBe('Hoy, 9:12');
    });

    it('says yesterday for the day before, even late at night', () => {
        expect(sentLabel('2026-12-12T00:05:00+00:00', NOW)).toBe('Ayer, 18:05');
    });

    it('gives day and month for anything older', () => {
        expect(sentLabel('2026-12-10T13:48:00+00:00', NOW)).toBe(
            '10 dic, 7:48',
        );
    });

    it('gives the year too when it was another year', () => {
        expect(sentLabel('2025-11-03T18:00:00+00:00', NOW)).toBe(
            '3 nov 2025, 12:00',
        );
    });
});

describe('sentPhrase', () => {
    it('reads inside a sentence: today and yesterday in lower case, with the hour', () => {
        expect(sentPhrase('2026-12-12T15:12:00+00:00', NOW)).toBe(
            'hoy a las 9:12',
        );
        expect(sentPhrase('2026-12-12T00:05:00+00:00', NOW)).toBe(
            'ayer a las 18:05',
        );
    });

    it("says «a la» for one o'clock", () => {
        expect(sentPhrase('2026-12-12T07:30:00+00:00', NOW)).toBe(
            'hoy a la 1:30',
        );
    });

    it('gives the day, and the year when it was another one', () => {
        expect(sentPhrase('2026-12-10T13:48:00+00:00', NOW)).toBe(
            'el 10 dic a las 7:48',
        );
        expect(sentPhrase('2025-11-03T18:00:00+00:00', NOW)).toBe(
            'el 3 nov 2025 a las 12:00',
        );
    });
});

describe('noticeText', () => {
    it('has nothing to say of a request that repeats nobody', () => {
        expect(noticeText(null)).toBeNull();
    });

    it('names who has the same mobile', () => {
        expect(
            noticeText({
                kind: 'possible',
                field: 'mobile',
                name: 'Juan Pérez Salazar',
                deactivated: false,
            }),
        ).toBe('Mismo celular que Juan Pérez Salazar');
    });

    it('names who has the same name in the center', () => {
        expect(
            noticeText({
                kind: 'possible',
                field: 'name',
                name: 'Ana López',
                deactivated: false,
            }),
        ).toBe('Mismo nombre que Ana López, en este centro');
    });

    it('says who already has that email, and when that person left', () => {
        expect(
            noticeText({
                kind: 'exists',
                field: 'email',
                name: 'Luis Garza',
                deactivated: false,
            }),
        ).toBe('Luis Garza ya tiene ese correo');
        expect(
            noticeText({
                kind: 'exists',
                field: 'email',
                name: 'Luis Garza',
                deactivated: true,
            }),
        ).toBe('Luis Garza ya tiene ese correo (dado de baja)');
    });

    it('says a request was sent twice', () => {
        expect(
            noticeText({
                kind: 'repeated',
                field: null,
                name: null,
                deactivated: false,
            }),
        ).toBe('Ya envió otra solicitud');
    });

    it('still warns when the person it repeats is gone', () => {
        expect(
            noticeText({
                kind: 'possible',
                field: null,
                name: null,
                deactivated: false,
            }),
        ).toBe('Puede estar repetido');
    });
});

describe('contactLine', () => {
    it('shows the mobile as people read it before the email', () => {
        expect(
            contactLine({ mobile: '+528145678901', email: 'ana@correo.mx' }),
        ).toBe('81 4567 8901');
    });

    it('shows the email when there is no mobile', () => {
        expect(contactLine({ mobile: null, email: 'ana@correo.mx' })).toBe(
            'ana@correo.mx',
        );
    });
});

describe('tabCountLine', () => {
    it('says how many of how many the page shows, in the words of its tab', () => {
        expect(tabCountLine('pending', 5, 15)).toBe('5 de 15 por revisar');
        expect(tabCountLine('repeated', 1, 1)).toBe('1 de 1 repetida');
        expect(tabCountLine('approved', 25, 40)).toBe('25 de 40 aprobadas');
        expect(tabCountLine('rejected', 2, 2)).toBe('2 de 2 rechazadas');
    });
});

describe('requestsQuery', () => {
    it('sends only what differs from the inbox as it opens', () => {
        expect(requestsQuery({ tab: 'pending', q: '  ', link: '' })).toEqual(
            {},
        );
    });

    it('sends the tab, the text and the link when there are', () => {
        expect(
            requestsQuery({ tab: 'approved', q: ' ana ', link: 'abc' }),
        ).toEqual({ tab: 'approved', q: 'ana', link: 'abc' });
    });
});

describe('bulkLimit', () => {
    const limit = { used: 47, amount: 50, remaining: 3, over: false };

    it('says nothing when the plan has no limit or room for all of them', () => {
        expect(bulkLimit(5, null)).toBeNull();
        expect(bulkLimit(3, limit)).toBeNull();
    });

    it('says how many seats are left and how many to take out', () => {
        expect(bulkLimit(5, limit)).toBe(
            'Tu plan tiene lugar para 3 personas más. Quita 2 de la selección o pide una ampliación.',
        );
    });

    it('speaks of one person when one seat is left', () => {
        expect(bulkLimit(2, { ...limit, remaining: 1 })).toBe(
            'Tu plan tiene lugar para 1 persona más. Quita 1 de la selección o pide una ampliación.',
        );
    });

    it('says the plan is full when no seat is left', () => {
        expect(bulkLimit(2, { ...limit, remaining: 0, over: true })).toBe(
            'Tu plan ya cubre a todas las personas que incluye. Quita las 2 de la selección o pide una ampliación.',
        );
    });
});
