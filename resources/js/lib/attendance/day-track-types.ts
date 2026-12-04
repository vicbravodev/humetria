/** The shapes of DayTrack: a day's marks in minutes, and where its parts fall on the shared window. */

export type TrackMarkKind = 'online' | 'offline' | 'correction' | 'asked';

export type TrackMark = {
    /** Minutes from the start of the day; past 1440 it is the next day. */
    at: number;
    kind: TrackMarkKind;
    /** «Entrada», «Salida». */
    label: string;
    /** What the mark is (`start`, `break_start`, `break_end`, `end`): the stretches pair by it. */
    type: string;
};

export type TrackDay = {
    marks: readonly TrackMark[];
    scheduledStart: number | null;
    /** How the start agreed is said when it is not its own clock: «09:00 en Oficinas Tijuana», a day begun on a visit. */
    scheduledSaid?: string;
    /** Minutes of tolerance after the scheduled start. */
    tolerance: number;
    overtimeMinutes: number;
    /** More than twelve hours in the day: its overtime is serious. */
    overTwelve: boolean;
    /** `running`: still on shift; `stale`: no end for over sixteen hours. */
    open: 'running' | 'stale' | null;
};

export type TrackWindow = { from: number; to: number };

export type TrackSegmentKind =
    | 'worked'
    | 'overtime'
    | 'pause'
    | 'open'
    | 'asked';

export type TrackSegment = {
    kind: TrackSegmentKind;
    from: number;
    /** `null` for the open stretch, which has no end. */
    to: number | null;
    left: number;
    width: number;
    serious: boolean;
    /** An open stretch drawn before its mark (the start is missing), not after it (the end is). */
    before: boolean;
    tip: string;
};

export type TrackPoint = {
    percent: number;
    kind: TrackMarkKind;
    label: string;
    time: string;
    tip: string;
};

export type TrackLayout = {
    segments: TrackSegment[];
    marks: TrackPoint[];
    schedule: { percent: number; tolerance: number; tip: string } | null;
    said: string;
};
