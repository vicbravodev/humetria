import type { OvertimeState } from '@/types/attendance-overtime';

/** Where the authorization of a day with overtime stands (criterio 2.10), with RH's reason once decided; null for whoever only reads. */
export type OvertimeApproval = { status: OvertimeState; reason: string | null };

const BADGES: Record<
    OvertimeState,
    { label: string; variant: 'warning' | 'success' | 'destructive' }
> = {
    pending: { label: 'Extra por autorizar', variant: 'warning' },
    authorized: { label: 'Extra autorizado', variant: 'success' },
    not_authorized: { label: 'Extra no autorizado', variant: 'destructive' },
};

function state(value: unknown): OvertimeState | null {
    return value === 'pending' ||
        value === 'authorized' ||
        value === 'not_authorized'
        ? value
        : null;
}

/**
 * The authorization of a day as the server tells it, to spread on the day; anything that is not one is left out. RH's page
 * gets it straight from its props: null on a day without it.
 */
export function approvalOf(json: unknown): {
    overtimeApproval?: OvertimeApproval | null;
} {
    const status =
        typeof json === 'object' && json !== null && 'status' in json
            ? state(json.status)
            : null;
    const reason =
        typeof json === 'object' && json !== null && 'reason' in json
            ? json.reason
            : null;

    return status === null
        ? {}
        : {
              overtimeApproval: {
                  status,
                  reason: typeof reason === 'string' ? reason : null,
              },
          };
}

/** «Extra por autorizar», «Extra autorizado», «Extra no autorizado» (board MiSemana). */
export function approvalBadge(status: OvertimeState) {
    return BADGES[status];
}
