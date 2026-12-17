import type { Paginated } from './demos';

/**
 * The tabs of RH's overview: every person, each answer to the week, whoever was away with nothing to answer (#240), and the
 * weeks near the year's limits.
 */
export type OverviewView =
    | 'all'
    | 'pending'
    | 'disputed'
    | 'confirmed'
    | 'away'
    | 'at_risk';

/** The week the overview shows: its Monday and Sunday, whether it ended, and the weeks around it (null: still to come). */
export type OverviewWeek = {
    start: string;
    end: string;
    over: boolean;
    previous: string;
    next: string | null;
};

/** A person's week in RH's overview: their hours, the limits broken and their answer. Never a position or a device. */
export type OverviewPerson = {
    id: string;
    name: string;
    jobTitle: string;
    center: string;
    ordinaryMinutes: number;
    overtimeMinutes: number;
    /** Worked on a rest day: neither ordinary nor overtime (criterio 2.9). */
    restDayMinutes: number;
    flags: string[];
    /** `away`: away with vacations or a leave, nothing marked and no week opened, so nothing to answer. */
    status: 'pending' | 'confirmed' | 'disputed' | 'away';
    atRisk: boolean;
    /** Without an agreed schedule they are held to 8 h a day with no rest day, until RH sets one. */
    hasSchedule: boolean;
    /** Without one in the week, when their first starts if it is already there. */
    scheduleStartsOn: string | null;
    /** Minutes worked each day, Monday to Sunday, and of them the overtime: what the week ribbon draws. */
    days: { worked: number; overtime: number }[];
    /** The days of the week they were away with vacations or a leave (0 Monday to 6 Sunday): not days they missed. */
    absentDays: number[];
    /** False for a person who left: they stay in view while their week is disputed. */
    active: boolean;
    /** What they disputed and, once RH resolved it, RH's note; null for a week never disputed. */
    dispute: OverviewDispute | null;
    /** The hours of the internal cap of their base center the week went past (criterio 2.3); null under it or with none. */
    overInternalCap: number | null;
};

/**
 * A person's dispute of their week: their reason in their words and, once resolved, RH's note to them. Both null for a
 * viewer, who only reads that the week was disputed (free text that may be medical).
 */
export type OverviewDispute = {
    /** The week's answer, to resolve it. */
    id: string;
    reason: string | null;
    resolution: string | null;
};

/** A center in use with its active people, its zones and the screens that show its code. */
export type OverviewCenter = {
    id: string;
    name: string;
    people: number;
    zones: number;
    screens: number;
};

/** What a center still needs before its people can mark in it. */
export type SetupCenterNeed = 'zone' | 'screen';

/** How far the company is from the first mark (SetupProgress): counts and a few names, never a position or a device. */
export type AttendanceSetup = {
    /** The day the registro is mandatory (LFT art. 132-XXXIV), Y-m-d, and the days left to it. */
    deadline: string;
    daysLeft: number;
    /** Whether the policy asks for the QR on site, so a center needs a screen that shows the code. */
    requiresQr: boolean;
    centers: {
        done: number;
        total: number;
        /** Up to five centers that cannot take a mark yet, with what each lacks. */
        pending: { id: string; name: string; needs: SetupCenterNeed[] }[];
    };
    schedules: { done: number; total: number; pending: string[] };
    devices: { done: number; total: number };
    policy: { done: number; total: number };
    /**
     * Who has a CURP, which the registro names each person by (Disposición Cuarta, fr. III): up to five names that lack
     * it, and the date the company's size puts on it (Transitorio Segundo) with the days left; no date up to 10 people.
     */
    identity: {
        done: number;
        total: number;
        pending: string[];
        due: string | null;
        daysToDue: number | null;
    };
    /** Zones smaller than the accuracy the policy accepts, one per center, five at most. */
    findings: {
        center: { id: string; name: string };
        zone: string;
        radius: number;
        tolerance: number;
    }[];
};

export type AttendanceSetupProps = {
    setup: AttendanceSetup;
    canManage: boolean;
};

export type AttendanceOverviewProps = {
    week: OverviewWeek;
    center: { id: string; name: string } | null;
    filters: { q: string; status: OverviewView };
    counts: Record<OverviewView, number>;
    pendingCorrections: number;
    /** What the last closed week still lacks, while the one shown is under way; null once it closed. */
    lastClosed: {
        start: string;
        end: string;
        pending: number;
        disputed: number;
    } | null;
    /** Marks made without a connection that nobody reviewed and have flags or are over a week old. */
    offlineNeedsReview: number;
    centersWithoutZones: number;
    setup: AttendanceSetup;
    /** The hours of everyone in scope, ordinary, overtime and on rest days, in minutes. */
    hours: {
        ordinaryMinutes: number;
        overtimeMinutes: number;
        restDayMinutes: number;
    };
    people: Paginated<OverviewPerson>;
    /** Of everyone in scope this week: near the year's weekly cap of overtime (80 % of it or more), and over it. */
    overtimeCap: { near: number; over: number };
    /** Of them, whose week went past the internal cap of their base center (criterio 2.3): it only warns. */
    internalCapExceeded: number;
    /** «Hoy», whatever week is shown: each center in its own zone. */
    today: OverviewToday;
    /** Of them, how many marked today on a visit at a center enabled for them (criterio 4.2). */
    visitingToday: number;
    /** Whether the company has a center in use: without one the next step is to add it. */
    hasCenters: boolean;
    canManage: boolean;
};

/**
 * «Hoy» of the overview, counts only: who has a start time today (and is not resting nor away), who of them arrived, who
 * has not though their start and the tolerance passed, who started late, who works today with no start time, and
 * yesterday's days left with no end; the company's tolerance in minutes.
 */
export type OverviewToday = {
    expected: number;
    arrived: number;
    notArrived: number;
    late: number;
    withoutStart: number;
    openYesterday: number;
    /** The tolerance the centers in view share; null when they differ (criterio 4.1). */
    tolerance: number | null;
};

/** A zone of a center: where it is (its center) only for whoever may change it. */
export type AttendanceZone = {
    id: string;
    name: string;
    radius: number;
    latitude?: number;
    longitude?: number;
};

export type AttendanceCenterProps = {
    center: { id: string; name: string; mainActivity: string };
    /** The zone its days, shifts and lateness are measured in, named with its offset: «Hora del Noroeste, UTC−8 · Tijuana». */
    timezone: { value: string; label: string };
    /** Its address in one line, where the map of a new zone opens; null for whoever cannot add zones. */
    centerAddress: string | null;
    /** Its active people. */
    people: number;
    zones: Paginated<AttendanceZone>;
    kiosks: Paginated<KioskScreen>;
    /** «Hoy de visita» (criterio 4.2): the active people of other centers who may mark here, and who did today. */
    visitors: {
        enabled: number;
        today: Paginated<{
            id: string;
            name: string;
            center: string;
            since: string;
        }>;
    };
    canManage: boolean;
    /** Seconds each code of its screens lasts (config/attendance.php). */
    qrSeconds: number;
    /** Whether the policy asks for the QR on site, and how many of its screens already show the code. */
    requiresQr: boolean;
    screens: number;
    /** The meters of imprecision the policy accepts in a reading: a zone smaller than this is a risk. */
    tolerance: number;
};

/** A QR screen of a center: issued until it shows the code, active once seen, revoked. Local times; never its token. */
/** A QR screen just issued (or issued again), shown once: how to open it on the tablet. */
export type KioskHandoff = {
    name: string;
    /** The QR of its link, for the tablet's camera. */
    qr: string;
    /** Six digits to type where there is no camera; null when none could be given. */
    code: string | null;
    /** Where the tablet types it. */
    codeUrl: string;
    codeMinutes: number;
};

export type KioskScreen = {
    id: string;
    /** What RH calls it («Entrada principal»). */
    name: string;
    state: 'issued' | 'active' | 'revoked';
    issuedAt: string;
    lastSeenAt: string | null;
    revokedAt: string | null;
    /** Whether RH allowed it to take marks with a badge and a PIN (criterio 4.2). */
    mayPunch: boolean;
};
