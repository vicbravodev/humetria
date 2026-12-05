import type { Paginated } from './demos';

/** The tabs of «Horas extra»: the days that wait for a decision and the decided ones. */
export type OvertimeTab = 'pending' | 'decided';

export type OvertimeState = 'pending' | 'authorized' | 'not_authorized';

/** A day with overtime of a person (OvertimePages): the reason only for whoever manages attendance, never for the viewer. */
export type OvertimeDayRow = {
    employeeId: string;
    name: string;
    center: string | null;
    /** Y-m-d, the local date of the day. */
    date: string;
    minutes: number;
    status: OvertimeState;
    reason: string | null;
    decidedBy: string | null;
    /** The hours of the internal cap its week went past; null under it or with no cap. */
    overInternalCap: number | null;
};

export type OvertimeProps = {
    tab: OvertimeTab;
    search: string;
    counts: Record<OvertimeTab, number>;
    /** Whether the company or any center asks to authorize overtime. */
    required: boolean;
    canDecide: boolean;
    days: Paginated<OvertimeDayRow>;
};
