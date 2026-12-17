import { describe, expect, it } from 'vitest';
import {
    deadlineText,
    joinNames,
    setupHref,
    setupProgress,
    setupReview,
    setupSteps,
    stepBadge,
} from '@/lib/attendance/setup';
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

describe('joinNames', () => {
    it('reads a list as a sentence', () => {
        expect(joinNames([])).toBe('');
        expect(joinNames(['Ana'])).toBe('Ana');
        expect(joinNames(['Ana', 'Bob'])).toBe('Ana y Bob');
        expect(joinNames(['Ana', 'Bob', 'Carla'])).toBe('Ana, Bob y Carla');
    });
});

describe('deadlineText', () => {
    it('counts the days left to 1 January 2027', () => {
        expect(deadlineText(53)).toBe('Faltan 53 días');
        expect(deadlineText(1)).toBe('Falta 1 día');
        expect(deadlineText(0)).toBe('Ya es obligatorio');
    });
});

describe('setupProgress', () => {
    it('counts the steps that are complete, out of five', () => {
        expect(setupProgress(base)).toEqual({ done: 0, total: 5 });
        expect(
            setupProgress({
                ...base,
                devices: { done: 6, total: 6 },
                policy: { done: 1, total: 1 },
            }),
        ).toEqual({ done: 2, total: 5 });
        expect(setupProgress(done)).toEqual({ done: 5, total: 5 });
    });

    it('counts a step with nobody to count as complete: there is nothing left to do', () => {
        expect(
            setupProgress({
                ...done,
                schedules: { done: 0, total: 0, pending: [] },
                devices: { done: 0, total: 0 },
                identity: { ...done.identity, done: 0, total: 0 },
            }),
        ).toEqual({ done: 5, total: 5 });
    });
});

describe('setupSteps', () => {
    it('says what each pending step needs and where to do it', () => {
        const [centers, schedules, devices, policy] = setupSteps(base);

        expect(centers).toMatchObject({
            key: 'centers',
            title: 'Centros listos',
            done: 0,
            total: 2,
            complete: false,
            text: 'Planta Norte necesita activar su pantalla QR. Oficinas Centro necesita zona y pantalla.',
            action: 'Terminar Planta Norte',
            target: { page: 'center', id: 'c1' },
        });
        expect(schedules).toMatchObject({
            key: 'schedules',
            title: 'Horarios fijados',
            done: 4,
            total: 6,
            text: 'Bob Díaz y Elena Vega no tienen horario: sus horas extra pueden salir de más.',
            action: 'Fijar 2 horarios',
            target: { page: 'schedules' },
        });
        expect(devices).toMatchObject({
            key: 'devices',
            title: 'Teléfonos vinculados',
            text: 'Faltan 4 personas. Invítalas desde Accesos: cada una recibe su invitación por correo y crea su llave.',
            action: 'Vincular 4 teléfonos',
            target: { page: 'access' },
        });
        expect(policy).toMatchObject({
            key: 'policy',
            title: 'Política revisada',
            text: 'Hoy usas los valores de inicio. Revísalos antes de que alguien marque.',
            action: 'Revisar política',
            target: { page: 'policy' },
        });
    });

    it('names the need of a center in the singular and the plural', () => {
        const [centers] = setupSteps({
            ...base,
            centers: {
                done: 1,
                total: 2,
                pending: [{ id: 'c2', name: 'Oficinas', needs: ['zone'] }],
            },
        });

        expect(centers?.text).toBe('Oficinas necesita una zona.');
        expect(centers?.action).toBe('Terminar Oficinas');
    });

    it('speaks of one person in the singular', () => {
        const [, schedules, devices] = setupSteps({
            ...base,
            schedules: { done: 5, total: 6, pending: ['Bob Díaz'] },
            devices: { done: 5, total: 6 },
        });

        expect(schedules?.text).toBe(
            'Bob Díaz no tiene horario: sus horas extra pueden salir de más.',
        );
        expect(schedules?.action).toBe('Fijar 1 horario');
        expect(devices?.text).toBe(
            'Falta 1 persona. Invítalas desde Accesos: cada una recibe su invitación por correo y crea su llave.',
        );
        expect(devices?.action).toBe('Vincular 1 teléfono');
    });

    it('says a step is done, with no action', () => {
        const steps = setupSteps(done);

        expect(steps).toHaveLength(5);
        expect(steps.every((step) => step.complete)).toBe(true);
        expect(steps.every((step) => step.action === null)).toBe(true);
        expect(steps[0]?.text).toBe('Todos tus centros pueden recibir marcas.');
        expect(steps[1]?.text).toBe('Todas las personas tienen horario.');
        expect(steps[2]?.text).toBe(
            'Todas las personas vincularon su teléfono.',
        );
        expect(steps[3]?.text).toBe('Ya revisaste tu política.');
        expect(steps[4]?.text).toBe('Todas las personas tienen CURP.');
        expect(steps[4]?.due).toBeNull();
    });

    it('adds how many more lack a schedule when only some are named', () => {
        const [, schedules] = setupSteps({
            ...base,
            schedules: {
                done: 1,
                total: 6,
                pending: ['Ana', 'Bob', 'Carla'],
            },
        });

        expect(schedules?.text).toBe(
            'Ana, Bob, Carla y 2 más no tienen horario: sus horas extra pueden salir de más.',
        );
    });
});

describe('setupHref', () => {
    it('sends each step to the page where it is done, already narrowed to who lacks it', () => {
        expect(setupHref('acme', { page: 'center', id: 'c1' })).toBe(
            '/admin/acme/attendance/centers/c1',
        );
        expect(setupHref('acme', { page: 'schedules' })).toBe(
            '/admin/acme/attendance/schedules?status=unscheduled',
        );
        expect(setupHref('acme', { page: 'access' })).toBe(
            '/admin/acme/access?status=not_invited',
        );
        expect(setupHref('acme', { page: 'policy' })).toBe(
            '/admin/acme/attendance/policy',
        );
        expect(setupHref('acme', { page: 'employees' })).toBe(
            '/admin/acme/employees?without_curp=1',
        );
    });
});

describe('stepBadge', () => {
    it('says a step is ready or how far it is, with its count, and that a step of one is still missing', () => {
        const [centers, schedules, devices, policy] = setupSteps(base);
        const [readyCenters, , , readyPolicy] = setupSteps(done);

        expect(readyCenters && stepBadge(readyCenters)).toEqual({
            label: 'Listo · 2 de 2',
            variant: 'success',
        });
        expect(readyPolicy && stepBadge(readyPolicy)).toEqual({
            label: 'Listo',
            variant: 'success',
        });
        expect(schedules && stepBadge(schedules)).toEqual({
            label: '4 de 6',
            variant: 'warning',
        });
        expect(devices && stepBadge(devices)).toEqual({
            label: '2 de 6',
            variant: 'warning',
        });
        expect(centers && stepBadge(centers)).toEqual({
            label: '0 de 2',
            variant: 'secondary',
        });
        expect(policy && stepBadge(policy)).toEqual({
            label: 'Falta',
            variant: 'secondary',
        });
    });
});

describe('setupReview', () => {
    it('opens the whole page of a step already done, to look it over', () => {
        expect(setupReview('acme', 'centers')).toEqual({
            label: 'Ver los centros',
            href: '/admin/acme/attendance/centers',
        });
        expect(setupReview('acme', 'schedules')).toEqual({
            label: 'Ver horarios',
            href: '/admin/acme/attendance/schedules',
        });
        expect(setupReview('acme', 'devices')).toEqual({
            label: 'Ver accesos',
            href: '/admin/acme/access',
        });
        expect(setupReview('acme', 'policy')).toEqual({
            label: 'Ver la política',
            href: '/admin/acme/attendance/policy',
        });
        expect(setupReview('acme', 'identity')).toEqual({
            label: 'Ver empleados',
            href: '/admin/acme/employees',
        });
    });
});
