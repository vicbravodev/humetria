import { describe, expect, it } from 'vite-plus/test';
import {
    agreementLine,
    badgeCodeGroups,
    badgeLines,
    phoneLine,
} from '@/lib/attendance/person-badge';

const badge = {
    issuedAt: '2026-12-03T16:05:00+00:00',
    pinChosen: true,
    lockedUntil: null,
};

describe('the badge in words (criterio 5.5)', () => {
    it('writes the code in groups of four, as the tablet asks for it', () => {
        expect(badgeCodeGroups('K7M2Q9XR4T8P')).toBe('K7M2-Q9XR-4T8P');
    });

    it('says since when, whether the PIN was chosen and nothing of a lock that is not there', () => {
        expect(badgeLines(badge)).toEqual({
            since: 'Tiene gafete desde el 3 de diciembre de 2026.',
            pin: 'Ya eligió su PIN.',
            lock: null,
        });
    });

    it('reads the day at the hour of Mexico City, not in UTC', () => {
        expect(
            badgeLines({ ...badge, issuedAt: '2026-12-04T03:00:00+00:00' })
                .since,
        ).toBe('Tiene gafete desde el 3 de diciembre de 2026.');
    });

    it('says the PIN is chosen at the tablet, and until when a lock lasts', () => {
        expect(
            badgeLines({
                ...badge,
                pinChosen: false,
                lockedUntil: '2026-12-03T16:20:00+00:00',
            }),
        ).toEqual({
            since: 'Tiene gafete desde el 3 de diciembre de 2026.',
            pin: 'Aún no elige su PIN: lo elige en la tableta la primera vez que use el gafete.',
            lock: 'Bloqueado hasta las 10:20 por cinco PIN equivocados seguidos.',
        });
    });
});

describe('how the person marks', () => {
    it('says the phone with a key, and without one whether the tablet is the way', () => {
        expect(phoneLine(true, null)).toBe(
            'Con su teléfono: tiene una llave de acceso en uso.',
        );
        expect(phoneLine(false, null)).toBe(
            'Aún no vincula su teléfono: no puede marcar hasta hacerlo o tener gafete.',
        );
        expect(phoneLine(false, badge)).toBe(
            'Sin teléfono vinculado: marca en la tableta del centro con su gafete y su PIN.',
        );
    });

    it('says the agreement was accepted with the badge at the tablet, never the badge', () => {
        expect(agreementLine(null, false)).toBe(
            'Aún no acepta la versión vigente: se le pide antes de su siguiente marca.',
        );
        expect(agreementLine(4, false)).toBe(
            'Aceptó la versión vigente (versión 4).',
        );
        expect(agreementLine(4, true)).toBe(
            'Aceptó la versión vigente (versión 4) con su gafete y su PIN en la tableta del centro.',
        );
    });
});
