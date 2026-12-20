import { describe, expect, it } from 'vitest';
import { curpNotice, setupSteps, stepBadge } from '@/lib/attendance/setup';
import type { AttendanceSetup } from '@/types';

const base: AttendanceSetup = {
    deadline: '2027-01-01',
    daysLeft: 53,
    requiresQr: true,
    centers: {
        done: 0,
        total: 2,
        pending: [
            { id: 'c1', name: 'Planta Norte', needs: ['screen'] },
            { id: 'c2', name: 'Oficinas Centro', needs: ['zone', 'screen'] },
        ],
    },
    schedules: { done: 4, total: 6, pending: ['Bob Díaz', 'Elena Vega'] },
    devices: { done: 2, total: 6 },
    policy: { done: 0, total: 1 },
    identity: {
        done: 258,
        total: 320,
        pending: ['Ana López', 'Bruno Salas', 'Elena Vega'],
        due: '2027-05-01',
        daysToDue: 136,
    },
    findings: [],
};

const done: AttendanceSetup = {
    ...base,
    centers: { done: 2, total: 2, pending: [] },
    schedules: { done: 6, total: 6, pending: [] },
    devices: { done: 6, total: 6 },
    policy: { done: 1, total: 1 },
    identity: {
        done: 6,
        total: 6,
        pending: [],
        due: '2027-05-01',
        daysToDue: 136,
    },
};

describe('the CURP step', () => {
    it('names who lacks a CURP, where it is captured and the date the authority asks for it', () => {
        const identity = setupSteps(base)[4];

        expect(identity).toMatchObject({
            key: 'identity',
            title: 'CURP de las personas',
            done: 258,
            total: 320,
            complete: false,
            text: '258 de 320 personas tienen CURP. Faltan Ana López, Bruno Salas, Elena Vega y 59 más. Se captura en el expediente de cada una o en la carga por CSV.',
            due: 'Antes del 1 de mayo de 2027 · quedan 136 días',
            action: 'Capturar CURP',
            target: { page: 'employees' },
        });
    });

    it('speaks of one person, and of everyone named, without «n más»', () => {
        const one = setupSteps({
            ...base,
            identity: {
                ...base.identity,
                done: 5,
                total: 6,
                pending: ['Ana López'],
                daysToDue: 1,
            },
        })[4];
        const two = setupSteps({
            ...base,
            identity: {
                ...base.identity,
                done: 4,
                total: 6,
                pending: ['Ana López', 'Bruno Salas'],
            },
        })[4];

        expect(one?.text).toBe(
            '5 de 6 personas tienen CURP. Falta Ana López. Se captura en el expediente de cada una o en la carga por CSV.',
        );
        expect(one?.due).toBe('Antes del 1 de mayo de 2027 · queda 1 día');
        expect(two?.text).toBe(
            '4 de 6 personas tienen CURP. Faltan Ana López y Bruno Salas. Se captura en el expediente de cada una o en la carga por CSV.',
        );
    });

    it('says the CURP is already asked for once its date arrives', () => {
        const identity = setupSteps({
            ...base,
            identity: { ...base.identity, daysToDue: 0 },
        })[4];

        expect(identity?.due).toBe('Obligatoria desde el 1 de mayo de 2027');
    });

    it('stays pending with no date when the company is too small to have one', () => {
        const identity = setupSteps({
            ...base,
            identity: {
                done: 6,
                total: 8,
                pending: ['Ana López', 'Bruno Salas'],
                due: null,
                daysToDue: null,
            },
        })[4];

        expect(identity?.complete).toBe(false);
        expect(identity?.due).toBeNull();
        expect(identity?.action).toBe('Capturar CURP');
    });
});

describe('curpNotice', () => {
    it('warns how many people lack a CURP and the days left to the date', () => {
        expect(curpNotice(base)).toEqual({
            date: '1 de mayo de 2027',
            text: 'el registro que entregas a la autoridad debe nombrar a cada persona con su CURP. A 62 personas les falta: quedan 136 días.',
        });
        expect(
            curpNotice({
                ...base,
                identity: {
                    ...base.identity,
                    done: 319,
                    pending: ['Ana López'],
                    daysToDue: 1,
                },
            })?.text,
        ).toBe(
            'el registro que entregas a la autoridad debe nombrar a cada persona con su CURP. A 1 persona le falta: queda 1 día.',
        );
        expect(
            curpNotice({
                ...base,
                identity: { ...base.identity, daysToDue: 0 },
            })?.text,
        ).toBe(
            'el registro que entregas a la autoridad debe nombrar a cada persona con su CURP. A 62 personas les falta.',
        );
    });

    it('says nothing when everyone has a CURP or the company has no date', () => {
        expect(curpNotice(done)).toBeNull();
        expect(
            curpNotice({
                ...base,
                identity: { ...base.identity, due: null, daysToDue: null },
            }),
        ).toBeNull();
    });
});

describe('stepBadge of the CURP', () => {
    it('marks the CURP as pending, with its count, even before anyone has one', () => {
        const identity = setupSteps(base)[4];
        const nobody = setupSteps({
            ...base,
            identity: { ...base.identity, done: 0, total: 1 },
        })[4];
        const ready = setupSteps(done)[4];

        expect(identity && stepBadge(identity)).toEqual({
            label: 'Pendiente · 258 de 320',
            variant: 'warning',
        });
        expect(nobody && stepBadge(nobody)).toEqual({
            label: 'Pendiente',
            variant: 'warning',
        });
        expect(ready && stepBadge(ready)).toEqual({
            label: 'Listo · 6 de 6',
            variant: 'success',
        });
    });
});
