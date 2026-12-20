import { identityStep } from '@/lib/attendance/setup-identity';
import { joinNames, plural } from '@/lib/attendance/setup-step';
import type { SetupStep } from '@/lib/attendance/setup-step';
import { center, centers } from '@/routes/tenant/attendance';
import { show as policy } from '@/routes/tenant/attendance/policy';
import { index as schedules } from '@/routes/tenant/attendance/schedules';
import { index as employees } from '@/routes/tenant/employees';
import { index as access } from '@/routes/tenant/worker-access';
import type { AttendanceSetup, SetupCenterNeed } from '@/types';

export { curpNotice } from '@/lib/attendance/setup-identity';
export { joinNames } from '@/lib/attendance/setup-step';
export type { SetupStep } from '@/lib/attendance/setup-step';

/** What is left to 1 January 2027, the day the registro de jornada is mandatory (LFT art. 132-XXXIV). */
export function deadlineText(daysLeft: number): string {
    if (daysLeft === 0) {
        return 'Ya es obligatorio';
    }

    return daysLeft === 1 ? 'Falta 1 día' : `Faltan ${daysLeft} días`;
}

/** «necesita activar su pantalla QR», «necesita una zona», «necesita zona y pantalla». */
function needText(needs: readonly SetupCenterNeed[]): string {
    if (needs.length === 2) {
        return 'necesita zona y pantalla';
    }

    return needs[0] === 'screen'
        ? 'necesita activar su pantalla QR'
        : 'necesita una zona';
}

/** «Ana y Bob no tienen horario», «Ana, Bob, Carla y 2 más no tienen horario»; one person has no «n más». */
function lackText(names: readonly string[], left: number): string {
    const more = left - names.length;

    return more > 0
        ? `${names.join(', ')} y ${more} más no tienen horario`
        : `${joinNames(names)} ${plural(left, 'no tiene', 'no tienen')} horario`;
}

function centersStep(setup: AttendanceSetup): SetupStep {
    const { done, total, pending } = setup.centers;
    const first = pending[0];

    return {
        key: 'centers',
        title: 'Centros listos',
        done,
        total,
        complete: first === undefined,
        text:
            first === undefined
                ? 'Todos tus centros pueden recibir marcas.'
                : pending
                      .map(
                          (center) =>
                              `${center.name} ${needText(center.needs)}.`,
                      )
                      .join(' '),
        action: first === undefined ? null : `Terminar ${first.name}`,
        due: null,
        target:
            first === undefined
                ? { page: 'policy' }
                : { page: 'center', id: first.id },
    };
}

function schedulesStep(setup: AttendanceSetup): SetupStep {
    const { done, total, pending } = setup.schedules;
    const left = total - done;

    return {
        key: 'schedules',
        title: 'Horarios fijados',
        done,
        total,
        complete: left === 0,
        text:
            left === 0
                ? 'Todas las personas tienen horario.'
                : `${lackText(pending, left)}: sus horas extra pueden salir de más.`,
        action:
            left === 0
                ? null
                : `Fijar ${left} ${plural(left, 'horario', 'horarios')}`,
        due: null,
        target: { page: 'schedules' },
    };
}

function devicesStep(setup: AttendanceSetup): SetupStep {
    const { done, total } = setup.devices;
    const left = total - done;

    return {
        key: 'devices',
        title: 'Teléfonos vinculados',
        done,
        total,
        complete: left === 0,
        text:
            left === 0
                ? 'Todas las personas vincularon su teléfono.'
                : `${plural(left, 'Falta 1 persona', `Faltan ${left} personas`)}. Invítalas desde Accesos: cada una recibe su invitación por correo y crea su llave.`,
        action:
            left === 0
                ? null
                : `Vincular ${left} ${plural(left, 'teléfono', 'teléfonos')}`,
        due: null,
        target: { page: 'access' },
    };
}

function policyStep(setup: AttendanceSetup): SetupStep {
    const { done, total } = setup.policy;

    return {
        key: 'policy',
        title: 'Política revisada',
        done,
        total,
        complete: done >= total,
        text:
            done >= total
                ? 'Ya revisaste tu política.'
                : 'Hoy usas los valores de inicio. Revísalos antes de que alguien marque.',
        action: done >= total ? null : 'Revisar política',
        due: null,
        target: { page: 'policy' },
    };
}

/** The five steps with their count, what each needs and where to do it. */
export function setupSteps(setup: AttendanceSetup): SetupStep[] {
    return [
        centersStep(setup),
        schedulesStep(setup),
        devicesStep(setup),
        policyStep(setup),
        identityStep(setup),
    ];
}

/** How many of the five steps are complete. */
export function setupProgress(setup: AttendanceSetup): {
    done: number;
    total: number;
} {
    const steps = setupSteps(setup);

    return {
        done: steps.filter((step) => step.complete).length,
        total: steps.length,
    };
}

/** The page where a step is done, already narrowed to the people who still lack it. */
export function setupHref(
    tenantSlug: string,
    target: SetupStep['target'],
): string {
    switch (target.page) {
        case 'center':
            return center({ tenant: tenantSlug, workCenter: target.id }).url;
        case 'schedules':
            return schedules(tenantSlug, { query: { status: 'unscheduled' } })
                .url;
        case 'access':
            return access(tenantSlug, { query: { status: 'not_invited' } }).url;
        case 'policy':
            return policy(tenantSlug).url;
        case 'employees':
            return employees(tenantSlug, { query: { without_curp: '1' } }).url;
    }
}

/**
 * A step's chip: ready or how far it is, with its count («Listo · 5 de 5», «4 de 6»); a step of one, just ready or
 * missing. The CURP is always «Pendiente» while someone lacks it: the authority asks for it, it is not a step half done.
 */
export function stepBadge(step: SetupStep): {
    label: string;
    variant: 'success' | 'warning' | 'secondary';
} {
    const count = step.total > 1 ? `${step.done} de ${step.total}` : null;

    if (step.complete) {
        return {
            label: count === null ? 'Listo' : `Listo · ${count}`,
            variant: 'success',
        };
    }

    if (step.key === 'identity') {
        return {
            label: count === null ? 'Pendiente' : `Pendiente · ${count}`,
            variant: 'warning',
        };
    }

    return {
        label: count ?? 'Falta',
        variant: step.done > 0 ? 'warning' : 'secondary',
    };
}

/** The whole page of a step already done, unfiltered, to look it over. */
export function setupReview(
    tenantSlug: string,
    key: SetupStep['key'],
): { label: string; href: string } {
    switch (key) {
        case 'centers':
            return { label: 'Ver los centros', href: centers(tenantSlug).url };
        case 'schedules':
            return { label: 'Ver horarios', href: schedules(tenantSlug).url };
        case 'devices':
            return { label: 'Ver accesos', href: access(tenantSlug).url };
        case 'policy':
            return { label: 'Ver la política', href: policy(tenantSlug).url };
        case 'identity':
            return { label: 'Ver empleados', href: employees(tenantSlug).url };
    }
}
