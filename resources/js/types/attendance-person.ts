import type { WeekRequest } from '@/lib/attendance/correction';
import type { WeekDay, WeekMark, WeekSummary } from '@/lib/attendance/week';
import type { Option } from '@/lib/option-search';
import type { Paginated } from './demos';

/** Whether a mark read the center's code: `not_asked` where its mode never asks it (remote, field, trusted browser). */
export type MarkQr = 'read' | 'without' | 'not_asked';

/** Where a mark was against the zones, in words: never the point. */
export type MarkPlace =
    | 'in_zone'
    | 'out_of_zone'
    | 'no_zones'
    | 'unlocated'
    /** No position is taken there: trusted staff by the browser, or without a connection on a day of work from home. */
    | 'not_asked'
    /** Forgotten at the end of the company's retention (criterio 7.2). */
    | 'erased'
    | 'field'
    | 'remote'
    | 'away'
    /** At the center's tablet, with a badge and a PIN: the screen is the place, no position is taken (criterio 3.4). */
    | 'kiosk';

/** What signed a mark: the person's passkey, the phone's key (plan B without a connection) or the badge and PIN at the tablet. */
export type MarkKey = 'passkey' | 'device_key' | 'app_key' | 'badge';

/**
 * A mark as RH's page of a person shows it: «Mi semana»'s, with how it was taken; a mark RH made says none of the three.
 * The zone, the meters and whether there is a point to see come only to whoever manages the registro.
 */
export type PersonMark = WeekMark & {
    qr: MarkQr | null;
    location: MarkPlace | null;
    key: MarkKey | null;
    zone?: string | null;
    meters?: number | null;
    accuracy?: number | null;
    located?: boolean;
    /** The center enabled for the person where it was taken, only on a visit (criterio 6.1). */
    visit?: string;
    /** A start after a day closed with its end (criterio 5.2), told by the server from the marks in effect. */
    returned?: boolean;
    /** What the person wrote on returning: only to whoever manages the registro, and none at the tablet or without a connection. */
    returnReason?: string | null;
};

export type PersonDay = Omit<WeekDay, 'marks'> & {
    marks: PersonMark[];
    /** The start agreed for the day, in minutes from midnight; null with none. */
    scheduledStart: number | null;
    /** Minutes of grace after it. */
    tolerance: number;
    /**
     * A day begun on a visit to a center on another clock (criterio 2.6): the center, and where its start agreed falls at this
     * page's clock (`at`, minutes from midnight; past 1440 on the next day). Null otherwise.
     */
    visitStart?: { center: string; at: number } | null;
};

/** One of the person's last weeks: its days for the ribbon, its hours, what is left to resolve and their answer. */
export type PersonWeekLine = {
    start: string;
    end: string;
    days: { worked: number; overtime: number; absent: boolean }[];
    ordinaryMinutes: number;
    overtimeMinutes: number;
    restDayMinutes: number;
    missingEnds: number;
    toVerify: number;
    /** Of a week that ended with no marks, the days of an agreed schedule left without cover. */
    uncoveredDays: number;
    status: string;
    /** The hours of the internal cap of their base center the week went past (criterio 2.3); null under it or with none. */
    overInternalCap: number | null;
};

/** A request of the person to correct their record, at the hour of their center. */
export type PersonCorrection = {
    id: string;
    type: string;
    date: string;
    time: string;
    status: string;
    /** What the person asked; null for whoever only reads the registro (M4). */
    reason: string | null;
    note: string | null;
    askedAt: string;
};

/** The schedule agreed (Monday first; null with none) beside what the person did on average in the last four weeks. */
export type PersonSchedule = {
    days: { minutes: number; start: number | null }[] | null;
    validFrom: string | null;
    remote: boolean;
    real: { start: number | null; end: number | null; days: number }[];
    /** With none in effect the week shown, when their first starts if it is already there. */
    startsOn: string | null;
};

/** The badge in use for the center's tablet (criterio 5.5): since when, whether the PIN was chosen, its lock; never its code. */
export type PersonBadge = {
    issuedAt: string;
    pinChosen: boolean;
    /** Until when five wrong PINs in a row lock it; null when it is not locked. */
    lockedUntil: string | null;
};

export type AttendancePersonProps = {
    person: {
        id: string;
        name: string;
        jobTitle: string;
        center: string;
        active: boolean;
    };
    week: {
        start: string;
        end: string;
        previous: string;
        next: string | null;
        status: string;
        answeredAt: string | null;
        /** Answered with the badge and the PIN at the center's tablet instead of a key (criterio 6.1). */
        answeredWithBadge: boolean;
        /** The acta of the answer signed with the key: its level and folio; where it prints, only to whoever manages the registro. */
        answerActa: { label: string; url: string | null } | null;
        /** Whether the person disputed the week: also for whoever may not read their words. */
        disputed: boolean;
        disputeReason: string | null;
        resolution: string | null;
        blocked: string | null;
        uncoveredDays: string[];
        days: PersonDay[];
        requests: WeekRequest[];
        summary: WeekSummary;
    };
    weeks: PersonWeekLine[];
    /** The hire date, when the weeks start there instead of eight back. */
    weeksSince: string | null;
    corrections: Paginated<PersonCorrection>;
    pendingCorrections: number;
    schedule: PersonSchedule;
    /** The centers RH enabled for the person besides their own (`base`), in the order chosen (criterio 4.2). */
    alsoMarksIn: { base: string; centers: Option[] };
    /** Whether the person has a key in use: without one they cannot mark yet. */
    device: boolean;
    /** Their badge for the center's tablet; null with none. */
    badge: PersonBadge | null;
    /** The version of the agreement in force they accepted; null when they have not. */
    agreementVersion: number | null;
    /** Whether they accepted it with the badge and the PIN at the center's tablet (criterio 6.1). */
    agreementWithBadge: boolean;
    /** The acta of their signature of it, for RH to read: its level and folio, and where it prints; null before the actas. */
    agreementActa: { label: string; url: string } | null;
    canManage: boolean;
};
