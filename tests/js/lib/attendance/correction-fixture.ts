import type { CorrectionDetail, CorrectionItem } from '@/types';

export const item = (
    id: string,
    type: string,
    requested: string,
    previous: string | null = null,
    extra: Partial<CorrectionItem> = {},
): CorrectionItem => ({
    id,
    markId: previous === null ? null : `mark-${type}`,
    type,
    requestedAt: `2026-12-02 ${requested}`,
    previousAt: previous === null ? null : `2026-12-02 ${previous}`,
    status: 'pending',
    reason: 'Me equivoqué',
    note: null,
    ...extra,
});

const mark = (type: string, time: string) => ({
    id: `mark-${type}`,
    type,
    time,
    nextDay: false,
});

/** Wednesday 2 December: marked at 00:36–00:43 by mistake, and what is asked in its place. */
export function wednesday(
    leaving = '18:58',
    over: Partial<CorrectionDetail> = {},
): CorrectionDetail {
    return {
        id: 's',
        person: { name: 'Víctor Bravo', jobTitle: 'Operaciones' },
        day: '2026-12-02',
        askedAt: '2026-12-04 09:24',
        ageDays: 0,
        status: 'pending',
        items: [
            item('s', 'start', '08:56', '00:36'),
            item('bs', 'break_start', '12:58', '00:37'),
            item('be', 'break_end', '14:06', '00:39'),
            item('e', 'end', leaving, '00:43'),
        ],
        record: [
            mark('start', '00:36'),
            mark('break_start', '00:37'),
            mark('break_end', '00:39'),
            mark('end', '00:43'),
        ],
        effect: {
            sequenceOk: leaving === '18:58',
            reopensWeeks: ['2026-11-30'],
            noSchedule: true,
            restDay: false,
        },
        support: null,
        resolvedBy: null,
        resolvedAt: null,
        oneNotice: false,
        ...over,
    };
}
