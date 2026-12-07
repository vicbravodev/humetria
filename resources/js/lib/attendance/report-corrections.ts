import type { ReportCorrection } from '@/types';

/** The changes one same asker made for one same reason. */
export type CorrectionGroup = {
    requested: boolean;
    reason: string;
    changes: string[];
};

/** A day's corrections told once per asker and reason, each group where its first one came. */
export function groupCorrections(
    corrections: readonly ReportCorrection[],
): CorrectionGroup[] {
    const groups = new Map<string, CorrectionGroup>();

    for (const { change, requested, reason } of corrections) {
        const key = JSON.stringify([requested, reason]);
        const group = groups.get(key) ?? { requested, reason, changes: [] };
        group.changes.push(change);
        groups.set(key, group);
    }

    return [...groups.values()];
}

/** Who asked for a change, by role only. */
export const askedBy = (requested: boolean): string =>
    requested ? 'a petición de la persona' : 'por RH';

/** «5 correcciones · 4 a petición de la persona, 1 por RH»: what the folded list says. */
export function correctionsSummary(
    corrections: readonly ReportCorrection[],
): string {
    const total = corrections.length;
    const asked = corrections.filter((one) => one.requested).length;
    const who =
        asked === 0 || asked === total
            ? askedBy(asked > 0)
            : `${asked} ${askedBy(true)}, ${total - asked} ${askedBy(false)}`;

    return `${total} ${total === 1 ? 'corrección' : 'correcciones'} · ${who}`;
}
