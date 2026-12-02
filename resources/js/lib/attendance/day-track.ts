/**
 * The geometry and the words of «la línea del día» (DayTrack): one day as a row on an axis of hours shared by every row of
 * its block, the stretches worked shaded, the overtime as the tail of the last stretch, the pause dotted, the stretch without
 * an end open, and each mark by its shape. Nothing here draws: the component places what this computes.
 */

import {
    clock,
    duration,
    percentIn,
    trackTicks,
    trackWindow,
} from '@/lib/attendance/day-track-time';
import type {
    TrackDay,
    TrackLayout,
    TrackMark,
    TrackMarkKind,
    TrackPoint,
    TrackSegment,
    TrackSegmentKind,
    TrackWindow,
} from '@/lib/attendance/day-track-types';

export { clock, duration, trackTicks, trackWindow };
export type {
    TrackDay,
    TrackLayout,
    TrackMark,
    TrackMarkKind,
    TrackPoint,
    TrackSegment,
    TrackSegmentKind,
    TrackWindow,
};

const MARK_SUFFIX: Record<TrackMarkKind, string> = {
    online: '',
    offline: ' (sin conexión)',
    correction: ' (corregida)',
    asked: ' (la que se pide)',
};

type Part = {
    kind: TrackSegmentKind;
    from: number;
    to: number | null;
    tip: string;
    serious?: boolean;
};

const span = (part: Part, window: TrackWindow): TrackSegment => ({
    kind: part.kind,
    from: part.from,
    to: part.to,
    left: percentIn(part.from, window),
    width:
        part.to === null
            ? 0
            : percentIn(part.to, window) - percentIn(part.from, window),
    serious: part.serious ?? false,
    tip: part.tip,
});

const OPEN_TIP = {
    stale: 'Sin marca de fin por más de 16 h: este tramo no cuenta hasta que se corrija',
    missing:
        'Sin marca de salida: este tramo no cuenta hasta que se corrija o se agregue',
};

type Stretch = { start: TrackMark; end: TrackMark; isLast: boolean };

function stretch(
    day: TrackDay,
    window: TrackWindow,
    { start, end, isLast }: Stretch,
): TrackSegment[] {
    if (start.kind === 'asked' || end.kind === 'asked') {
        return [
            span(
                {
                    kind: 'asked',
                    from: start.at,
                    to: end.at,
                    tip: `Tramo que se sumaría si la apruebas: de ${clock(start.at)} a ${clock(end.at)} · ${duration(end.at - start.at)}`,
                },
                window,
            ),
        ];
    }

    const extra = isLast ? Math.min(day.overtimeMinutes, end.at - start.at) : 0;
    const cut = end.at - extra;
    const parts: Part[] = [];

    if (cut > start.at) {
        parts.push({
            kind: 'worked',
            from: start.at,
            to: cut,
            tip: `Trabajó de ${clock(start.at)} a ${clock(cut)} · ${duration(cut - start.at)}`,
        });
    }

    if (extra > 0) {
        parts.push({
            kind: 'overtime',
            from: cut,
            to: end.at,
            tip: `Tiempo extra · ${duration(extra)}: los últimos minutos del día, de ${clock(cut)} a ${clock(end.at)}`,
            serious: day.overTwelve,
        });
    }

    return parts.map((part) => span(part, window));
}

function segmentsOf(
    day: TrackDay,
    marks: readonly TrackMark[],
    window: TrackWindow,
): TrackSegment[] {
    const segments: TrackSegment[] = [];
    const pairs = Math.floor(marks.length / 2);

    for (let index = 0; index < pairs; index++) {
        const start = marks[index * 2];
        const end = marks[index * 2 + 1];
        const before = marks[index * 2 - 1];

        if (start === undefined || end === undefined) {
            continue;
        }

        if (before !== undefined) {
            segments.push(
                span(
                    {
                        kind: 'pause',
                        from: before.at,
                        to: start.at,
                        tip: `Pausa de ${clock(before.at)} a ${clock(start.at)} · ${duration(start.at - before.at)}`,
                    },
                    window,
                ),
            );
        }

        segments.push(
            ...stretch(day, window, {
                start,
                end,
                isLast: index === pairs - 1,
            }),
        );
    }

    const dangling = marks.length % 2 === 1 ? marks.at(-1) : undefined;

    if (dangling !== undefined && day.open !== 'running') {
        segments.push(
            span(
                {
                    kind: 'open',
                    from: dangling.at,
                    to: null,
                    tip:
                        day.open === 'stale'
                            ? OPEN_TIP.stale
                            : OPEN_TIP.missing,
                },
                window,
            ),
        );
    }

    return segments;
}

function pointOf(mark: TrackMark, window: TrackWindow): TrackPoint {
    const time = clock(mark.at);

    return {
        percent: percentIn(mark.at, window),
        kind: mark.kind,
        label: mark.label,
        time,
        tip: `${mark.label} ${time}${MARK_SUFFIX[mark.kind]}`,
    };
}

function scheduleOf(
    day: TrackDay,
    window: TrackWindow,
): TrackLayout['schedule'] {
    if (day.scheduledStart === null) {
        return null;
    }

    const percent = percentIn(day.scheduledStart, window);
    const tolerance =
        day.tolerance > 0
            ? percentIn(day.scheduledStart + day.tolerance, window) - percent
            : 0;
    const within =
        day.tolerance > 0 ? ` · con tolerancia de ${day.tolerance} min` : '';

    return {
        percent,
        tolerance,
        tip: `Entrada pactada ${clock(day.scheduledStart)}${within}`,
    };
}

/** Where every part of one day falls on the shared window, with what each one says on hover and to a screen reader. */
export function trackDay(day: TrackDay, window: TrackWindow): TrackLayout {
    const marks = [...day.marks].sort((a, b) => a.at - b.at);
    const points = marks.map((mark) => pointOf(mark, window));

    return {
        segments: segmentsOf(day, marks, window),
        marks: points,
        schedule: scheduleOf(day, window),
        said:
            points.length === 0
                ? 'sin marcas'
                : points.map((point) => point.tip).join(', '),
    };
}
