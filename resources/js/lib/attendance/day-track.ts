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
    before?: boolean;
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
    before: part.before ?? false,
    tip: part.tip,
});

const OPEN_TIP = {
    stale: 'Sin marca de fin por más de 16 h: este tramo no cuenta hasta que se corrija',
    missing:
        'Sin marca de salida: este tramo no cuenta hasta que se corrija o se agregue',
    noStart:
        'Sin marca de entrada: este tramo no cuenta hasta que se corrija o se agregue',
};

/** After these a stretch is a pause: the person was out until the next mark. */
const PAUSED_AFTER = new Set(['break_start', 'end']);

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

/**
 * The stretches between the marks, paired by what each mark is (as the printed sheet does): after a start or the end of a
 * break the person worked, after a break or an end they were out. A day whose first mark is not a start lacks its start:
 * the stretch before that mark is open; one whose last mark is not an end lacks its end, and the stretch after it is.
 */
function segmentsOf(
    day: TrackDay,
    marks: readonly TrackMark[],
    window: TrackWindow,
): TrackSegment[] {
    const segments: TrackSegment[] = [];
    const first = marks[0];
    const last = marks.at(-1);

    if (first !== undefined && first.type !== 'start') {
        segments.push(
            span(
                {
                    kind: 'open',
                    from: first.at,
                    to: null,
                    tip: OPEN_TIP.noStart,
                    before: true,
                },
                window,
            ),
        );
    }

    const lastWorked = marks.findLastIndex(
        (mark, index) =>
            index < marks.length - 1 && !PAUSED_AFTER.has(mark.type),
    );

    marks.slice(0, -1).forEach((start, index) => {
        const end = marks[index + 1];

        if (end === undefined) {
            return;
        }

        segments.push(
            ...(PAUSED_AFTER.has(start.type)
                ? [
                      span(
                          {
                              kind: 'pause',
                              from: start.at,
                              to: end.at,
                              tip: `Pausa de ${clock(start.at)} a ${clock(end.at)} · ${duration(end.at - start.at)}`,
                          },
                          window,
                      ),
                  ]
                : stretch(day, window, {
                      start,
                      end,
                      isLast: index === lastWorked,
                  })),
        );
    });

    if (last !== undefined && last.type !== 'end' && day.open !== 'running') {
        segments.push(
            span(
                {
                    kind: 'open',
                    from: last.at,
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
        tip: `Entrada pactada ${day.scheduledSaid ?? clock(day.scheduledStart)}${within}`,
    };
}

/** Where every part of one day falls on the shared window, with what each one says on hover and to a screen reader. */
export function trackDay(day: TrackDay, window: TrackWindow): TrackLayout {
    const marks = [...day.marks].sort((a, b) => a.at - b.at);
    const points = marks.map((mark) => pointOf(mark, window));

    const segments = segmentsOf(day, marks, window);
    const missing = segments
        .filter((segment) => segment.kind === 'open')
        .map((segment) =>
            segment.before ? 'sin marca de entrada' : 'sin marca de salida',
        );

    return {
        segments,
        marks: points,
        schedule: scheduleOf(day, window),
        said:
            points.length === 0
                ? 'sin marcas'
                : [...points.map((point) => point.tip), ...missing].join(', '),
    };
}
