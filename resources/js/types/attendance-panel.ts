import type { AttendanceCenterProps, OverviewCenter } from './attendance';
import type { Paginated } from './demos';

/** How the people of a center mark: as the company's policy says, or in the field, from their phone wherever they are. */
export type CenterMarkMode = 'company' | 'field';

/**
 * A center of the overview with how its people mark: whether its rules ask for the QR (its own over the company's) and how
 * many rules of its own it applies (criterio 4.1).
 */
export type ModedCenter = OverviewCenter & {
    mode: CenterMarkMode;
    requiresQr: boolean;
    ownRules: number;
};

/** One rule a center may keep of its own (criterio 4.1): its own value, null to inherit, beside the company's. */
export type CenterRule =
    | { key: 'out_of_zone'; own: OutOfZone | null; company: OutOfZone }
    | {
          key: 'require_qr_onsite' | 'require_qr_breaks';
          own: boolean | null;
          company: boolean;
      };

/** A center's rules and whether the company lets them apply («Los centros pueden cambiarla»). */
export type CenterRules = { allowed: boolean; items: CenterRule[] };

/**
 * One rule of time a center may keep of its own (criterio 4.1), that applies also in the field: its own value, null to
 * inherit, beside the company's. The center's cap 0 is none; the company's null is none.
 */
export type TimeRule =
    | { key: 'late_tolerance_minutes'; own: number | null; company: number }
    | {
          key: 'overtime_requires_authorization';
          own: boolean | null;
          company: boolean;
      }
    | {
          key: 'internal_overtime_cap_hours';
          own: number | null;
          company: number | null;
      };

/** A center's rules of time and the legal weekly overtime cap of the year in course: the most its own cap may be. */
export type TimeRules = { legalOvertimeCapHours: number; items: TimeRule[] };

/** What happens to a mark outside every zone. */
export type OutOfZone = 'block' | 'allow_and_flag';

/** The centers in use, a page at a time, and whether the policy asks for the QR: what a center lacks depends on it. */
export type AttendanceCentersPageProps = {
    centers: Paginated<ModedCenter>;
    requiresQr: boolean;
};

/** A center of the registro with how its people mark. */
export type AttendanceCenterPageProps = AttendanceCenterProps & {
    mode: CenterMarkMode;
    rules: CenterRules;
    timeRules: TimeRules;
};

/** The company's policy of the registro, as saved or the defaults it starts with. */
export type AttendancePolicy = {
    outOfZone: OutOfZone;
    maxAccuracyM: number;
    /** The QR is obligatory on the start and the end of the day. */
    requireQrOnsite: boolean;
    /** The QR is obligatory on the break marks too. */
    requireQrBreaks: boolean;
    trustedMayUseBrowser: boolean;
    retentionMonths: number;
    /** Minutes after a start time that still count as on time: the lateness is shown, never sanctioned. */
    lateToleranceMinutes: number;
    /** Every day with overtime waits for a decision (criterio 2.10). */
    overtimeRequiresAuthorization: boolean;
    /** The company's weekly overtime cap in whole hours, that only warns; null is none (criterio 2.3). */
    internalOvertimeCapHours: number | null;
};

export type AttendancePolicyProps = {
    policy: AttendancePolicy;
    /** The legal weekly overtime cap of the year in course: the most the internal cap may be. */
    legalOvertimeCapHours: number;
    /** False while RH has not saved one: the page shows the defaults. */
    saved: boolean;
    canManage: boolean;
    /** The centers in use that mark in the field instead of by this policy. */
    fieldCenters: number;
    /** «Los centros pueden cambiarla»: on or off, whether whoever reads may move it (the owner), and the centers keeping a rule of their own. */
    centerRules: { allowed: boolean; canChange: boolean; centers: number };
};

/** The tabs of the schedules page: everyone, with an agreed schedule, and without one. */
export type ScheduleView = 'all' | 'scheduled' | 'unscheduled' | 'drifted';

/** Minutes agreed by ISO weekday, «1» Monday to «7» Sunday; 0 is a rest day. */
export type WeekMinutes = Partial<Record<string, number>>;

/** The start time of each weekday as minutes from midnight; a day with none is null. */
export type StartTimes = Partial<Record<string, number | null>>;

/**
 * How the lunch counts toward the day (criterio 2.6, «Comida»): its half hour in a continuous day (art. 63), all of it when
 * the person cannot leave (art. 64), none in a discontinuous day (more than an hour, free to leave).
 */
export type LunchRule = 'continuous' | 'on_site' | 'discontinuous';

/** The week a person agreed (criterio 2.6): the hours of each day, the shift and where they work. */
export type AgreedWeek = {
    shiftType: 'day' | 'night' | 'mixed';
    workMode: 'onsite' | 'remote';
    minutes: WeekMinutes;
    /** The minute of the day each weekday starts, when RH set any: a day with none is null. */
    starts: StartTimes | null;
    /** The minutes of lunch of each working day, apart from the hours; null when RH set none, 0 for no lunch. */
    lunchMinutes: number | null;
    /** How that lunch counts; null exactly when the minutes are. */
    lunchRule: LunchRule | null;
};

/** An agreed week from a day on: each day is read with the one in effect that day. */
export type WorkSchedule = AgreedWeek & {
    /** The first day it applies (Y-m-d); null for one that began with no start date: «desde siempre». */
    validFrom: string | null;
};

/** A person on the schedules page, with their schedule or null: held to 8 h a day with no rest day until RH sets one. */
export type SchedulePerson = {
    id: string;
    name: string;
    jobTitle: string;
    center: string;
    /** The one in effect today. */
    schedule: WorkSchedule | null;
    /** The ones that have not started, the soonest first. */
    upcoming: WorkSchedule[];
    /** The ones that already ended, the newest first. */
    history: WorkSchedule[];
    /** On «Desfasados»: how far from their schedule they work, averaged over the last 4 weeks (ScheduleDrift). */
    drift?: ScheduleDrift | null;
};

/** The average day of the last 4 weeks against the one agreed, in minutes, over the `days` measured. */
export type ScheduleDrift = {
    days: number;
    planned: number;
    worked: number;
    /** Worked minus planned: above 0 works more than agreed. */
    difference: number;
};

/**
 * The year's weekly ordinary maximum (art. 59 and transitorio segundo), its weekly overtime cap (transitorio cuarto) and
 * each shift's daily ordinary limit (art. 61), in minutes: the server's LegalLimits, the one place these numbers live.
 */
export type WeeklyMaximum = {
    year: number;
    minutes: number;
    overtimeMinutes: number;
    dailyMinutes: Record<WorkSchedule['shiftType'], number>;
};

export type AttendanceSchedulesProps = {
    center: { id: string; name: string } | null;
    filters: { q: string; status: ScheduleView };
    counts: Record<ScheduleView, number>;
    /** How many people with a schedule work each weekday, Monday first: whom to expect. */
    coverage: number[];
    weeklyMaximum: WeeklyMaximum;
    /** Today in the company's calendar (Y-m-d): where a new schedule starts unless RH picks another day. */
    today: string;
    people: Paginated<SchedulePerson>;
    canManage: boolean;
};
