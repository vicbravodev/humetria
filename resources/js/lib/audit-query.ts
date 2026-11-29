import type { AuditFilters } from '@/types';

/** The trail's filters as its address carries them: only the ones in use. */
export function auditQuery(
    filters: AuditFilters,
): Partial<Record<keyof AuditFilters, string>> {
    const q = filters.q.trim();

    return {
        ...(q === '' ? {} : { q }),
        ...(filters.kind === '' ? {} : { kind: filters.kind }),
        ...(filters.family === '' ? {} : { family: filters.family }),
        ...(filters.company === '' ? {} : { company: filters.company }),
        ...(filters.from === '' ? {} : { from: filters.from }),
        ...(filters.to === '' ? {} : { to: filters.to }),
    };
}

/** Whether any filter narrows the trail: an empty list is then the filters' doing. */
export function auditFiltered(filters: AuditFilters): boolean {
    return Object.keys(auditQuery(filters)).length > 0;
}
