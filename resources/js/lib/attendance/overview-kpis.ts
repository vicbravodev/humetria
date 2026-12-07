import { duration } from '@/lib/attendance/week-text';
import type { AttendanceOverviewProps } from '@/types';

/** What the three figures of the week read from the overview: never the people of one page, always the whole scope. */
export type OverviewKpiInput = Pick<
    AttendanceOverviewProps,
    | 'counts'
    | 'pendingCorrections'
    | 'offlineNeedsReview'
    | 'hours'
    | 'overtimeCap'
> & {
    over: boolean;
    /** Whether the one reading may decide: whoever only reads is told what waits is RH's. */
    canManage: boolean;
};

/** A part of a bar: what it says, its share of the whole in whole percent and the token of its fill. */
export type KpiPart = {
    key: string;
    label: string;
    percent: string;
    tone: string;
};

export type OverviewKpis = {
    resolve: { label: string; total: number; note: string; parts: KpiPart[] };
    confirmed: { value: string; done: number; all: number; note: string };
    overtime: { value: string; note: string; parts: KpiPart[] };
};

const plural = (count: number, one: string, many: string): string =>
    `${count} ${count === 1 ? one : many}`;

/** The parts with something in them, each with its share of their sum. */
function parts(
    items: { key: string; value: number; label: string; tone: string }[],
): KpiPart[] {
    const whole = items.reduce((sum, item) => sum + item.value, 0);

    return items
        .filter((item) => item.value > 0)
        .map(({ key, value, label, tone }) => ({
            key,
            label,
            percent: String(Math.round((value / whole) * 100)),
            tone,
        }));
}

function resolveKpi(input: OverviewKpiInput): OverviewKpis['resolve'] {
    const items = [
        {
            key: 'corrections',
            value: input.pendingCorrections,
            label: plural(
                input.pendingCorrections,
                'corrección de día',
                'correcciones de día',
            ),
            tone: 'bg-primary',
        },
        {
            key: 'offline',
            value: input.offlineNeedsReview,
            label: plural(
                input.offlineNeedsReview,
                'marca sin conexión',
                'marcas sin conexión',
            ),
            tone: 'bg-risk-medio',
        },
        {
            key: 'disputed',
            value: input.counts.disputed,
            label: plural(input.counts.disputed, 'objeción', 'objeciones'),
            tone: 'bg-risk-alto',
        },
    ];
    const total = items.reduce((sum, item) => sum + item.value, 0);

    const whose = input.canManage ? 'tuya' : 'de RH';

    return {
        label: input.canManage ? 'Por resolver' : 'Pendientes de RH',
        total,
        note:
            total === 0
                ? `Nada espera una decisión ${whose}.`
                : `Esperan una decisión ${whose}.`,
        parts: parts(items),
    };
}

/** Who is near the weekly cap and who went over it; without either, whether any other limit is at risk. */
function overtimeNote({ counts, overtimeCap }: OverviewKpiInput): string {
    const { near, over } = overtimeCap;

    if (near + over === 0) {
        return counts.at_risk === 0
            ? 'Nadie cerca de un tope legal.'
            : `${plural(counts.at_risk, 'persona', 'personas')} cerca o por encima de un tope legal`;
    }

    return [
        near === 0
            ? ''
            : `${plural(near, 'persona', 'personas')} cerca del tope semanal`,
        over === 0
            ? ''
            : `${over} ${over === 1 ? 'lo rebasó' : 'lo rebasaron'}`,
    ]
        .filter((part) => part !== '')
        .join(' · ');
}

/**
 * The three figures of «La semana» (board Resumen): what waits for a decision of RH, the weeks confirmed and the overtime,
 * each with what its bar draws.
 */
export function overviewKpis(input: OverviewKpiInput): OverviewKpis {
    const { counts, hours } = input;
    // Whoever was away all week with nothing marked has no week to answer (#240): neither confirmed nor silent.
    const answering = counts.all - counts.away;
    const share = Math.round((counts.confirmed / Math.max(answering, 1)) * 100);
    const away =
        counts.away === 0
            ? ''
            : ` ${plural(counts.away, 'persona ausente no tiene', 'personas ausentes no tienen')} semana que responder.`;

    return {
        resolve: resolveKpi(input),
        confirmed: {
            value: `${counts.confirmed} de ${answering}`,
            done: counts.confirmed,
            all: answering,
            note: input.over
                ? `${share} %.${away} El silencio no cuenta como conformidad.`
                : 'Cada persona confirma su semana cuando termina el domingo.',
        },
        overtime: {
            value: duration(hours.overtimeMinutes),
            note: overtimeNote(input),
            parts: parts([
                {
                    key: 'ordinary',
                    value: hours.ordinaryMinutes,
                    label: `${duration(hours.ordinaryMinutes)} ordinarias`,
                    tone: 'bg-primary',
                },
                {
                    key: 'overtime',
                    value: hours.overtimeMinutes,
                    label: `${duration(hours.overtimeMinutes)} extra`,
                    tone: 'bg-risk-medio',
                },
                {
                    // Neither ordinary nor overtime (criterio 2.9): apart, and only when somebody worked one.
                    key: 'rest_day',
                    value: hours.restDayMinutes,
                    label: `${duration(hours.restDayMinutes)} en descanso`,
                    tone: 'bg-chart-4',
                },
            ]),
        },
    };
}
