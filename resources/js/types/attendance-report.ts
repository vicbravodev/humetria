import type { OvertimeState } from './attendance-overtime';
import type { MarkPlace, MarkQr } from './attendance-person';
import type { Paginated } from './demos';

/** One day of a person in the report for the authority: local dates and times, minutes as criterio 2.9 splits them. */
/** One thing a correction changed: what, whether the person asked for it, and the reason given. */
export type ReportCorrection = {
    change: string;
    requested: boolean;
    reason: string;
};

export type ReportDay = {
    date: string;
    start: string | null;
    end: string | null;
    endDate: string | null;
    breakMinutes: number;
    workedMinutes: number;
    ordinaryMinutes: number;
    doubleMinutes: number;
    tripleMinutes: number;
    restDayMinutes: number;
    /** Fuerte, Media, Básica or Corregida: the weakest of the day's marks; empty for a day away with no marks. */
    evidence: string;
    corrections: ReportCorrection[];
    /** Empty only for a day away in a week with no mark: nobody had to answer it. */
    confirmation: 'confirmado' | 'objetada' | 'sin confirmar' | '';
    flags: string[];
    /** Minutes late against the schedule's start time and the tolerance; null when there is none to compare. Informational. */
    lateMinutes?: number | null;
    /** The zone the day was read in, with its offset: «UTC−06:00 · America/Mexico_City»; empty with no marks left. */
    timezone?: string;
    /** Away that day with approved vacations or a leave, never its type; null when not. */
    absence?: 'vacation' | 'leave' | null;
    /** The day's marks in force, for RH to correct one. */
    marks?: ReportMark[];
    /** Who reviewed each of the day's marks made without a connection, and when: one per reviewed mark. */
    reviews?: ReportReview[];
    /** Where its overtime stands when the person's base center asks to authorize it (criterio 2.10): informs, never warns; null otherwise. Never RH's reason. */
    overtimeApproval?: OvertimeState | null;
};

/** The review in force of a mark made without a connection: the mark's time, the decision, who made it and when (local). */
export type ReportReview = {
    time: string;
    decision: 'verified' | 'incorrect';
    reviewer: string;
    reviewedAt: string;
};

/** A mark in force of a day of the report, at the local time of where it was taken. */
export type ReportMark = {
    id: string;
    type: string;
    date: string;
    time: string;
    /** How it was taken, as the printed sheet draws it: online (solid), without a connection (hollow) or by RH (a diamond). */
    kind?: 'online' | 'offline' | 'correction';
    /** Whether it read the center's code and where it fell against the zones; null for a mark RH made. Never the point. */
    qr?: MarkQr | null;
    location?: MarkPlace | null;
    /** The center enabled for the person where it was taken, only on a visit (criterio 6.1). */
    visit?: string;
};

/** A person with days in the report's period, each of them. */
export type ReportPerson = {
    /** Their own sheet to print or save as PDF. */
    printUrl: string;
    id: string;
    name: string;
    jobTitle: string;
    /** False for a person who left: they can no longer ask for a correction. */
    active: boolean;
    days: ReportDay[];
};

/** The report's figures over every person-day of the period. */
export type ReportSummary = {
    people: number;
    days: number;
    workedMinutes: number;
    confirmedPercent: number;
    withCorrections: number;
    unconfirmed: number;
    /** Days whose week the person confirmed. */
    confirmedDays: number;
    ordinaryMinutes: number;
    /** The double and triple minutes: what is paid beyond the ordinary. */
    overtimeMinutes: number;
    overTwelveDays: number;
    withoutEndDays: number;
    /** People with at least one flagged day / at least one day of a week no one answered. */
    flaggedPeople: number;
    unconfirmedPeople: number;
    /** Days with a mark made without a connection that RH has not reviewed. */
    toVerify: number;
    /** Days away with approved vacations / leave, worked or not: a day away with no marks is not among `days`. */
    vacationDays: number;
    leaveDays: number;
};

/** Which people the report lists: all, those with a flagged day or those with a week no one answered. */
export type ReportShow = 'all' | 'flagged' | 'unconfirmed';

/** A usual period the report offers: its first and last local day. */
export type ReportPreset = {
    key: 'this-week' | 'last-week' | 'last-month';
    label: string;
    from: string;
    to: string;
};

export type ReportPdf = {
    status: 'preparing' | 'ready' | 'failed';
    folio: string | null;
    pages: number | null;
    /** ISO 8601: until when it can be downloaded. */
    expiresAt: string | null;
    downloadUrl: string | null;
};

export type AttendanceReportProps = {
    center: { id: string; name: string } | null;
    period: { from: string; to: string };
    presets: ReportPreset[];
    /** How many days the screen shows and how many the CSV takes. */
    limits: { screenDays: number; exportDays: number };
    filters: { q: string; show: ReportShow };
    summary: ReportSummary | null;
    people: Paginated<ReportPerson> | null;
    /** The zone the center's days are read in, named with its offset: «Hora del Noroeste, UTC−8 · Tijuana». */
    timezone: { value: string; label: string };
    /** When the report was put together, as «Y-m-d H:i» in UTC and in the center's zone. */
    generatedAt: { utc: string; local: string } | null;
    exportUrl: string | null;
    /** The same rows as a JSON file another system loads (Séptima V); `null` with no center. */
    jsonUrl: string | null;
    /** Where the PDF is asked for (POST); `null` with no center or a period too long for it. */
    pdfUrl: string | null;
    /** The last PDF this person asked for this center and period: being prepared, ready for 24 hours, or failed. */
    pdf: ReportPdf | null;
    /** The sheet to print or save as PDF; `null` with no center or a period too long for it. */
    printUrl: string | null;
    /** A period too long for the screen: how many days it has and how many the screen shows; only its CSV is offered. */
    longPeriod: { days: number; maxOnScreen: number } | null;
};
