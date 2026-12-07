/** «Sus solicitudes de corrección» of the portal, read by day: asked together and resolved together. */
import type { WeekRequest } from '@/lib/attendance/correction';
import { list } from '@/lib/attendance/correction-blocks';
import { markName } from '@/lib/attendance/next-step';
import { dayTitle } from '@/lib/attendance/week-text';

export type RequestDay = {
    day: string;
    /** «Miércoles 2 · 4 marcas». */
    title: string;
    status: 'pending' | 'approved' | 'partial' | 'rejected';
    /** What still waits for RH, in the order of the record. */
    waiting: WeekRequest[];
    /** What is resolved, in words. */
    lines: string[];
};

/** «Miércoles 2». */
function shortDay(date: string): string {
    return dayTitle(date).split(' de ')[0] ?? '';
}

/** «Corregir el miércoles 2». */
export function sheetTitle(date: string): string {
    return `Corregir el ${shortDay(date).toLowerCase()}`;
}

export const REQUEST_DAY_BADGES = {
    pending: { variant: 'warning', label: 'Pendiente' },
    approved: { variant: 'success', label: 'Aprobada' },
    partial: { variant: 'warning', label: 'Aprobada en parte' },
    rejected: { variant: 'secondary', label: 'No aprobada' },
} as const;

/** Where the record has it: a time asked that does not fit never reorders the day. */
const moment = (request: WeekRequest): string =>
    `${request.date} ${request.previous ?? request.time} ${request.time}`;

const listed = (requests: readonly WeekRequest[]): string =>
    requests
        .map((one) => `${markName(one.type).toLowerCase()} ${one.time}`)
        .join(', ');

/** One line per outcome and per thing RH wrote. */
function resolvedLines(requests: readonly WeekRequest[]): string[] {
    const groups = Map.groupBy(
        requests.filter((one) => one.status !== 'pending'),
        (one) => JSON.stringify([one.status !== 'approved', one.note]),
    );

    return [...groups.entries()]
        .sort(([a], [b]) => a.localeCompare(b))
        .map(([, group]) => {
            const [first] = group;
            const outcome =
                first?.status === 'approved' ? 'Aprobada' : 'No aprobada';
            const note =
                typeof first?.note === 'string'
                    ? ` Recursos Humanos: «${first.note}»`
                    : '';

            return `${outcome}: ${listed(group)}.${note}`;
        });
}

function status(requests: readonly WeekRequest[]): RequestDay['status'] {
    const all = new Set(requests.map((one) => one.status));

    if (all.has('pending')) {
        return 'pending';
    }

    if (all.has('approved')) {
        return all.size === 1 ? 'approved' : 'partial';
    }

    return 'rejected';
}

export function requestDays(requests: readonly WeekRequest[]): RequestDay[] {
    const standing = requests.filter((one) => !one.superseded);

    return [...Map.groupBy(standing, (one) => one.day).entries()]
        .sort(([a], [b]) => b.localeCompare(a))
        .map(([day, group]) => {
            const ordered = group.toSorted((a, b) =>
                moment(a).localeCompare(moment(b)),
            );

            return {
                day,
                title: `${shortDay(day)} · ${group.length} ${group.length === 1 ? 'marca' : 'marcas'}`,
                status: status(group),
                waiting: ordered.filter((one) => one.status === 'pending'),
                lines: resolvedLines(ordered),
            };
        });
}

/** «Corrección pendiente: pide 08:56 y 18:58», in the order of the record; null with nothing waiting that day. */
export function pendingSaid(
    requests: readonly WeekRequest[],
    date: string,
): string | null {
    const waiting =
        requestDays(requests).find((one) => one.day === date)?.waiting ?? [];

    return waiting.length === 0
        ? null
        : `Corrección pendiente: pide ${list(waiting.map((one) => one.time))}`;
}
