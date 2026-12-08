import { describe, expect, it } from 'vite-plus/test';
import {
    markEvidence,
    markMeters,
    markState,
    markVisit,
    personTrack,
    qrTally,
    zoneTally,
} from '@/lib/attendance/person';
import type { PersonDay, PersonMark } from '@/types';

const mark = (overrides: Partial<PersonMark> = {}): PersonMark => ({
    id: 'm1',
    type: 'start',
    time: '08:00',
    nextDay: false,
    corrected: false,
    reason: null,
    evidence: 'strong',
    offline: false,
    review: null,
    qr: 'read',
    location: 'in_zone',
    key: 'passkey',
    ...overrides,
});

const day = (overrides: Partial<PersonDay> = {}): PersonDay => ({
    date: '2026-11-23',
    marks: [mark(), mark({ id: 'm2', type: 'end', time: '17:00' })],
    workedMinutes: 540,
    scheduledMinutes: 480,
    overtimeMinutes: 60,
    restDay: false,
    missingEnd: false,
    uncovered: false,
    scheduledStart: 480,
    tolerance: 10,
    ...overrides,
});

describe('personTrack', () => {
    it('draws each mark by how it was made, past midnight on the next day, with the agreed start', () => {
        const track = personTrack(
            day({
                marks: [
                    mark({ corrected: true }),
                    mark({
                        id: 'b',
                        type: 'break_start',
                        time: '12:00',
                        offline: true,
                    }),
                    mark({
                        id: 'c',
                        type: 'end',
                        time: '01:30',
                        nextDay: true,
                    }),
                ],
                workedMinutes: 721,
            }),
        );

        expect(track.marks).toEqual([
            { at: 480, kind: 'correction', label: 'Entrada', type: 'start' },
            {
                at: 720,
                kind: 'offline',
                label: 'Salida a comer',
                type: 'break_start',
            },
            { at: 1530, kind: 'online', label: 'Salida', type: 'end' },
        ]);
        expect(track).toMatchObject({
            scheduledStart: 480,
            tolerance: 10,
            overtimeMinutes: 60,
            overTwelve: true,
            open: null,
        });
    });

    it("draws the start agreed of a day begun on a visit where it falls at the base's clock, and says it at the visited one (criterio 2.6)", () => {
        const track = personTrack(
            day({
                scheduledStart: 540,
                visitStart: { center: 'Oficinas Tijuana', at: 660 },
            }),
        );

        expect(track).toMatchObject({
            scheduledStart: 660,
            scheduledSaid: '09:00 en Oficinas Tijuana',
        });
        expect(personTrack(day())).not.toHaveProperty('scheduledSaid');
    });

    it('keeps the labels of a visit short: the table under the line names the center (criterio 6.1)', () => {
        const track = personTrack(
            day({
                marks: [
                    mark({ visit: 'Oficinas Tijuana' }),
                    mark({ id: 'e', type: 'end', time: '17:00' }),
                ],
            }),
        );

        expect(track.marks.map((one) => one.label)).toEqual([
            'Entrada',
            'Salida',
        ]);
    });

    it('is still running when its last mark is not an end and nothing is missing', () => {
        expect(personTrack(day({ marks: [mark()] })).open).toBe('running');
        expect(
            personTrack(day({ marks: [mark()], missingEnd: true })).open,
        ).toBeNull();
        expect(personTrack(day({ marks: [] })).open).toBeNull();
        expect(personTrack(day({ workedMinutes: 720 })).overTwelve).toBe(false);
    });
});

describe('the tallies of a day', () => {
    it('counts the marks that read the code out of those that could', () => {
        expect(
            qrTally([
                mark(),
                mark({ qr: 'without' }),
                mark({ qr: 'not_asked' }),
                mark({ qr: null }),
            ]),
        ).toEqual({ met: 1, of: 2 });
        expect(qrTally([mark({ qr: 'not_asked' })])).toEqual({
            met: 0,
            of: 0,
            state: 'not_required',
        });
    });

    it('counts the marks in a zone out of those measured, and says field or remote instead', () => {
        expect(
            zoneTally([
                mark(),
                mark({ location: 'out_of_zone' }),
                mark({ location: 'unlocated' }),
                mark({ location: null }),
            ]),
        ).toEqual({ met: 1, of: 3 });
        expect(
            zoneTally([
                mark({ location: 'field' }),
                mark({ location: 'remote' }),
            ]),
        ).toEqual({ met: 0, of: 0, state: 'field' });
        expect(zoneTally([mark({ location: 'remote' })])).toEqual({
            met: 0,
            of: 0,
            state: 'remote',
        });
        expect(zoneTally([mark({ location: null })])).toEqual({
            met: 0,
            of: 0,
            state: 'not_required',
        });
    });

    it("says the marks at the center's tablet are there, not out of a zone nor not asked", () => {
        expect(zoneTally([mark({ location: 'kiosk' })])).toEqual({
            met: 0,
            of: 0,
            state: 'kiosk',
        });
        expect(zoneTally([mark({ location: 'kiosk' }), mark()])).toEqual({
            met: 1,
            of: 1,
        });
    });
});

describe('a mark in words', () => {
    it('says the code, the place (with the zone for who may see it) and the key', () => {
        expect(markEvidence(mark())).toEqual({
            qr: 'Leyó el código',
            place: 'Dentro de la zona',
            key: 'Su llave de acceso',
        });
        expect(markEvidence(mark({ zone: 'Zona almacén A' })).place).toBe(
            'Dentro de Zona almacén A',
        );
        expect(
            markEvidence(
                mark({
                    location: 'out_of_zone',
                    zone: null,
                    qr: 'without',
                    key: 'device_key',
                }),
            ),
        ).toEqual({
            qr: 'Sin código',
            place: 'Fuera de la zona',
            key: 'La llave del teléfono (plan B)',
        });
        expect(markEvidence(mark({ key: 'app_key' })).key).toBe(
            'La llave de la app en su teléfono',
        );
        expect(
            markEvidence(mark({ qr: null, location: null, key: null })),
        ).toEqual({ qr: '—', place: '—', key: '—' });
    });

    it("says a mark at the center's tablet was signed with the badge and the PIN, its place the screen (criterio 6.1)", () => {
        expect(
            markEvidence(
                mark({ qr: 'not_asked', location: 'kiosk', key: 'badge' }),
            ),
        ).toEqual({
            qr: 'No se pide',
            place: 'Tableta del centro',
            key: 'Su gafete y su PIN',
        });
    });

    it('says a mark was taken on a visit and where, and nothing of the rest (criterio 6.1)', () => {
        expect(markVisit(mark({ visit: 'Oficinas Tijuana' }))).toBe(
            'De visita en Oficinas Tijuana',
        );
        expect(markVisit(mark())).toBeNull();
    });

    it('gives the meters only when they came', () => {
        expect(markMeters(mark())).toBeNull();
        expect(markMeters(mark({ meters: 12, accuracy: 8 }))).toBe(
            'a 12 m del centro de la zona · precisión de 8 m',
        );
        expect(markMeters(mark({ meters: null, accuracy: 8 }))).toBe(
            'precisión de 8 m',
        );
    });

    it('says whether RH corrected it, and where the review of one made without a connection stands', () => {
        expect(markState(mark())).toEqual({ text: 'Completa', warn: false });
        expect(
            markState(
                mark({ corrected: true, reason: 'El torniquete falló.' }),
            ),
        ).toEqual({
            text: 'Corregida por RH · motivo: El torniquete falló.',
            warn: false,
        });
        expect(markState(mark({ corrected: true }))).toEqual({
            text: 'Corregida por RH',
            warn: false,
        });
        expect(markState(mark({ offline: true, review: 'pending' }))).toEqual({
            text: 'Sin conexión · por verificar',
            warn: true,
        });
        expect(markState(mark({ offline: true, review: 'verified' }))).toEqual({
            text: 'Sin conexión · verificada por RH',
            warn: false,
        });
        expect(
            markState(mark({ offline: true, review: 'incorrect' })).warn,
        ).toBe(true);
    });
});
