import type { CorrectionDetail, CorrectionItem } from '@/types';

/** A request of the day: `times` is the hour asked, after the one it corrects when it corrects one («00:36 08:56»). */
export const item = (
    id: string,
    type: string,
    times: string,
): CorrectionItem => {
    const [first = '', second] = times.split(' ');
    const previous = second === undefined ? null : first;

    return {
        id,
        markId: previous === null ? null : `mark-${type}`,
        type,
        requestedAt: `2026-12-02 ${second ?? first}`,
        previousAt: previous === null ? null : `2026-12-02 ${previous}`,
        status: 'pending',
        reason: 'Me equivoqué',
        note: null,
    };
};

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
            item('s', 'start', '00:36 08:56'),
            item('bs', 'break_start', '00:37 12:58'),
            item('be', 'break_end', '00:39 14:06'),
            item('e', 'end', `00:43 ${leaving}`),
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
