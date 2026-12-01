/** What a corrected start date does to one period, once RH confirms it. */
export type LeaveStartDatePeriod = {
    anniversaryOn: string;
    fromYears: number;
    toYears: number;
    fromDays: number;
    toDays: number;
};

/** A start date that changed after periods were granted with the earlier one, waiting for RH (criterio C-21). */
export type LeaveStartDateReview = {
    id: string;
    startOn: string;
    previousOn: string | null;
    periods: LeaveStartDatePeriod[];
    /** The anniversaries the new date cannot place: RH looks at them. */
    unplaced: string[];
    canConfirm: boolean;
};
