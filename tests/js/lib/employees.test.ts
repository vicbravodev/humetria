import { describe, expect, it } from 'vite-plus/test';

import {
    changeLine,
    employeeDetails,
    employeeQuery,
    deactivationReasons,
    formatMobile,
    headcountText,
    importButtonText,
    localToday,
    importStep,
    importStepState,
    importStats,
    importSummaryText,
    unionHeadcountText,
    withoutEmailText,
} from '@/lib/employees';

const none = {
    q: '',
    work_center: null,
    area: null,
    status: 'active' as const,
    without_email: false,
    without_curp: false,
};

describe('employeeQuery', () => {
    it('leaves out what does not narrow the list', () => {
        expect(employeeQuery(none)).toEqual({});
        expect(employeeQuery({ ...none, q: '   ' })).toEqual({});
    });

    it('keeps the text, the center, the area and the inactive status', () => {
        expect(
            employeeQuery({
                q: ' ana ',
                work_center: { value: 'c1', label: 'Planta Norte' },
                area: { value: 'a1', label: 'Ventas' },
                status: 'inactive',
                without_email: true,
                without_curp: true,
            }),
        ).toEqual({
            q: 'ana',
            work_center: 'c1',
            area: 'a1',
            status: 'inactive',
            without_email: '1',
            without_curp: '1',
        });
    });
});

describe('headcountText', () => {
    it('says how many people are active and in how many work centers', () => {
        expect(headcountText({ active: 90, work_centers: 2 })).toBe(
            '90 personas activas en 2 centros de trabajo.',
        );
        expect(headcountText({ active: 1, work_centers: 1 })).toBe(
            '1 persona activa en 1 centro de trabajo.',
        );
    });

    it('says nobody is active without naming centers', () => {
        expect(headcountText({ active: 0, work_centers: 0 })).toBe(
            'Nadie activo por ahora.',
        );
    });
});

describe('unionHeadcountText', () => {
    it('says how many people are active, without work centers', () => {
        expect(unionHeadcountText(90)).toBe('90 personas activas.');
        expect(unionHeadcountText(1)).toBe('1 persona activa.');
        expect(unionHeadcountText(0)).toBe('Nadie activo por ahora.');
    });
});

describe('employeeDetails', () => {
    const person = {
        name: 'Ana López',
        job_title: 'Operadora',
        employee_number: 'A-001',
        deactivated_on: null,
    };

    it('lists the position and the number, and since when a deactivated person is out', () => {
        expect(employeeDetails(person)).toBe('Operadora · A-001');
        expect(
            employeeDetails({ ...person, deactivated_on: '3 nov 2026' }),
        ).toBe('Operadora · A-001 · Baja el 3 nov 2026');
    });

    it('says why a deactivated person left', () => {
        expect(
            employeeDetails({
                ...person,
                deactivated_on: '3 nov 2026',
                deactivation_reason: 'Renuncia',
            }),
        ).toBe('Operadora · A-001 · Baja el 3 nov 2026 · Renuncia');
    });

    it('leaves out what is missing', () => {
        expect(
            employeeDetails({
                ...person,
                job_title: '',
                employee_number: null,
            }),
        ).toBe('');
    });

    it('does not repeat the company ID of someone shown by it', () => {
        expect(
            employeeDetails({ ...person, name: 'A-001', job_title: '' }),
        ).toBe('');
    });
});

describe('withoutEmailText', () => {
    it('names who has no email and how to see them', () => {
        expect(withoutEmailText(3)).toEqual({
            fact: '3 personas no tienen correo',
            action: 'Ver a las 3',
        });
        expect(withoutEmailText(1)).toEqual({
            fact: '1 persona no tiene correo',
            action: 'Ver quién es',
        });
    });
});

describe('importStep', () => {
    it('starts at uploading, reviews a file with problems and confirms a ready one', () => {
        expect(importStep(undefined)).toBe(1);
        expect(importStep({ status: 'invalid' })).toBe(2);
        expect(importStep({ status: 'ready' })).toBe(3);
    });
});

describe('formatMobile', () => {
    it('shows a Mexican mobile as people write it, without its +52', () => {
        expect(formatMobile('+525512345678')).toBe('55 1234 5678');
    });

    it('shows one of another country with its code', () => {
        expect(formatMobile('+14155552671')).toBe('+1 415 555 2671');
    });

    it('leaves anything else as it is', () => {
        expect(formatMobile('123')).toBe('123');
    });
});

describe('importSummaryText', () => {
    it('says what a ready file will do, in Spanish with its plurals', () => {
        expect(importSummaryText({ rows: 3, created: 1, updated: 2 })).toBe(
            'Listo para importar 3 empleados: 1 nuevo y 2 actualizados.',
        );
        expect(importSummaryText({ rows: 1, created: 0, updated: 1 })).toBe(
            'Listo para importar 1 empleado: 0 nuevos y 1 actualizado.',
        );
    });

    it('names the import button after the rows', () => {
        expect(importButtonText(1)).toBe('Importar 1 empleado');
        expect(importButtonText(20)).toBe('Importar 20 empleados');
    });
});

describe('importStepState', () => {
    it('marks the steps before the current one as done and the rest as next', () => {
        expect([1, 2, 3].map((n) => importStepState(n, 2))).toEqual([
            'done',
            'current',
            'next',
        ]);
    });
});

describe('importStats', () => {
    it('counts what a ready file adds and updates, with nothing to fix', () => {
        expect(
            importStats({
                status: 'ready',
                rows: 3,
                created: 2,
                updated: 1,
                errors: [],
            }).map((s) => [s.label, s.value]),
        ).toEqual([
            ['Personas nuevas', 2],
            ['Se actualizan', 1],
            ['Por corregir', 0],
        ]);
    });

    it('counts the rows to fix of a file with problems, as an alert', () => {
        const stats = importStats({
            status: 'invalid',
            rows: 5,
            created: 0,
            updated: 0,
            errors: [{ row: 2, messages: ['x'] }],
        });

        expect(stats.map((s) => [s.label, s.value, s.alert ?? false])).toEqual([
            ['Filas en el archivo', 5, false],
            ['Por corregir', 1, true],
        ]);
    });
});

describe('localToday', () => {
    it('is the day in Mexico City, not the UTC one', () => {
        // 03:00 UTC of the 12th is still the 11th at 21:00 in Mexico City.
        expect(localToday(new Date('2026-11-12T03:00:00Z'))).toBe('2026-11-11');
        expect(localToday(new Date('2026-11-12T07:00:00Z'))).toBe('2026-11-12');
    });
});

describe('deactivationReasons', () => {
    it('offers the six reasons of the catalog, in Spanish', () => {
        expect(deactivationReasons.map((reason) => reason.value)).toEqual([
            'resignation',
            'dismissal',
            'contract_end',
            'mutual_agreement',
            'death',
            'other',
        ]);
        expect(deactivationReasons[1]?.label).toBe('Rescisión o despido');
    });
});

describe('changeLine', () => {
    it('reads field, before and after', () => {
        expect(
            changeLine({
                label: 'Celular',
                before: '5511111111',
                after: '5522222222',
            }),
        ).toBe('Celular: 5511111111 → 5522222222');
    });
});
