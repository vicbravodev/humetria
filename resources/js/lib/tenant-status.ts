import { mxnWithCode } from '@/lib/mxn';
import { countOf } from '@/lib/plural';
import type { BadgeVariant, TenantFilters, TenantRow } from '@/types';

const VARIANTS: Record<TenantRow['status'], BadgeVariant> = {
    active: 'default',
    trial: 'default',
    not_started: 'outline',
    trial_ended: 'destructive',
    expired: 'destructive',
    read_only: 'secondary',
    suspended: 'destructive',
    archived: 'outline',
};

export function tenantStatusVariant(status: TenantRow['status']): BadgeVariant {
    return VARIANTS[status];
}

type ActivationCopy = { action: string; title: string; submit: string };

const ACTIVATE: ActivationCopy = {
    action: 'Activar',
    title: 'Activar empresa',
    submit: 'Activar',
};
const REACTIVATE: ActivationCopy = {
    action: 'Reactivar',
    title: 'Reactivar empresa',
    submit: 'Reactivar',
};

// An active company only moves its end date; a blocked one comes back.
const ACTIVATION: Record<TenantRow['status'], ActivationCopy> = {
    not_started: ACTIVATE,
    trial: ACTIVATE,
    active: {
        action: 'Cambiar vigencia',
        title: 'Cambiar vigencia',
        submit: 'Guardar',
    },
    trial_ended: REACTIVATE,
    expired: REACTIVATE,
    read_only: REACTIVATE,
    suspended: REACTIVATE,
    archived: REACTIVATE,
};

export function activationCopy(status: TenantRow['status']): ActivationCopy {
    return ACTIVATION[status];
}

/** What the console offers about the company's owner: invite the first one, or replace the one it has. */
export function ownerAction(owner: TenantRow['owner']): string {
    return owner === null ? 'Invitar owner' : 'Cambiar owner';
}

/** The company switcher's note for a company in trial. */
export function trialLabel(daysLeft: number): string {
    return daysLeft === 1
        ? 'Prueba · último día'
        : `Prueba · quedan ${daysLeft} días`;
}

/** The console's line under "Empresas": how many there are and, when any, how many trials end this week. */
export function companiesSummary(
    total: number,
    endingSoon: number,
    revenueCents = 0,
): string {
    const parts = [countOf(total, 'empresa', 'empresas')];

    if (revenueCents > 0) {
        parts.push(`${mxnWithCode(revenueCents)} al mes contratado`);
    }

    if (endingSoon > 0) {
        parts.push(
            endingSoon === 1
                ? '1 prueba termina esta semana'
                : `${endingSoon} pruebas terminan esta semana`,
        );
    }

    return parts.join(' · ');
}

/** The chips that narrow the console's list (who answers, seats almost used up, plan), only the ones set. */
function chips({
    manager = '',
    usage = '',
    plan = '',
}: TenantFilters): Partial<Record<'manager' | 'usage' | 'plan', string>> {
    return Object.fromEntries(
        Object.entries({ manager, usage, plan }).filter(
            ([, value]) => value !== '',
        ),
    );
}

/** The console's search and view as its address carries them: without the defaults. */
export function companiesQuery(
    filters: TenantFilters,
): Partial<Record<keyof TenantFilters, string>> {
    const q = filters.q.trim();

    return {
        ...(q === '' ? {} : { q }),
        ...(filters.status === 'all' ? {} : { status: filters.status }),
        ...chips(filters),
    };
}

/**
 * Whether an empty list is the filters' doing and not a console with no companies: the counts follow the search, so a
 * search that matches nothing also counts zero.
 */
export function tenantsFiltered(
    counts: { all: number },
    filters: TenantFilters,
): boolean {
    return (
        counts.all > 0 ||
        filters.q !== '' ||
        filters.status !== 'all' ||
        Object.keys(chips(filters)).length > 0
    );
}
