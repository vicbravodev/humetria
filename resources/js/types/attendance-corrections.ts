import type { Paginated } from './demos';

/** Where a person's request to correct their record stands. */
export type CorrectionStatus = 'pending' | 'approved' | 'rejected';

/** How a person's day of requests stands: `partial`, resolved with something approved and something rejected. */
export type CorrectionDayStatus = CorrectionStatus | 'partial';

/** One mark a person asks to change or add. Never a position. */
export type CorrectionItem = {
    id: string;
    /** The mark it corrects; null for a mark the person forgot. */
    markId: string | null;
    type: string;
    /** The time asked, local («Y-m-d H:i»). */
    requestedAt: string;
    /** The mark's time before the correction, local; null for a mark added. */
    previousAt: string | null;
    status: CorrectionStatus;
    /** What the person wrote and what RH answered; null for whoever only views (it may be medical). */
    reason: string | null;
    note: string | null;
};

/** A row of RH's queue: one person's day, with each mark it asks. */
export type CorrectionRow = {
    /** The request that has waited longest of the day. */
    id: string;
    person: { name: string; jobTitle: string };
    /** The day of the shift («Y-m-d»). */
    day: string;
    askedAt: string;
    /** Days it waits since it was asked. */
    ageDays: number;
    status: CorrectionDayStatus;
    items: CorrectionItem[];
};

/** The tabs of the queue: the requests by state, the marks made without a connection to verify and the deliveries not accepted. */
export type CorrectionView = CorrectionStatus | 'offline' | 'not_accepted';

export type CorrectionCounts = Record<CorrectionView, number>;

/** A mark of the day as it counts, local «H:i», and whether it falls after midnight (the day it belongs to began before). */
export type CorrectionMark = {
    id: string;
    type: string;
    time: string;
    nextDay: boolean;
};

/** What approving all that a day asks would do (CorrectionPreview): said before RH decides. */
export type CorrectionEffect = {
    /** False when approving all of it would leave the record out of order. */
    sequenceOk: boolean;
    /** The Mondays of the answered weeks that would reopen. */
    reopensWeeks: string[];
    noSchedule: boolean;
    restDay: boolean;
};

/** «Qué la respalda»: what the person's own record says around a pending request (CorrectionSupport). Times and counts only. */
export type CorrectionSupport = {
    /** Their schedule that day: start time («08:00») and minutes; null without a schedule. */
    schedule: { start: string | null; minutes: number } | null;
    /** On how many of the last `weeks` same weekdays they took a mark of the type asked, and between which times. */
    pattern: {
        weeks: number;
        days: number;
        earliest: string | null;
        latest: string | null;
    };
    /** The deliveries of their phone declared that day that were not accepted. */
    notAccepted: { type: string; time: string; reason: string | null }[];
    /** The requests they asked before this one in the same month («Y-m»), and of the same type. */
    previous: { month: string; total: number; sameType: number };
    /** Whole hours between the time asked and when they asked. */
    askedAfterHours: number;
};

/** The day in view: its row, its marks in the record, while pending what approving would do and what backs it, and who resolved it. */
export type CorrectionDetail = CorrectionRow & {
    record: CorrectionMark[];
    effect: CorrectionEffect | null;
    support: CorrectionSupport | null;
    resolvedBy: string | null;
    resolvedAt: string | null;
    /** Whether all of it was resolved at once: the person got one notice. */
    oneNotice: boolean;
};

/** What RH is warned of in a mark made without a connection (ReviewFlag). */
export type OfflineFlag =
    | 'wide_interval'
    | 'old_window'
    | 'no_position'
    | 'outside_zone'
    | 'zones_not_configured'
    | 'declared_adjusted';

/** A row of the tab «Sin conexión»: a mark that counts and no one reviewed. Never a position, a key, a ticket nor a device. */
export type OfflineMarkRow = {
    /** The id of the mark: what the actions of review take. */
    id: string;
    person: { name: string; jobTitle: string };
    type: string;
    /** The time counted, local to where it was taken («Y-m-d H:i»). */
    countedAt: string;
    /** How the server bounded it: by the window of a QR, or by the interval its ticket and neighbours prove. */
    basis: 'qr_window' | 'declared_interval';
    flags: OfflineFlag[];
    /** Days since it arrived. */
    ageDays: number;
};

/** The mark in view: its row, every hour named and who signed it. */
export type OfflineMarkDetail = OfflineMarkRow & {
    declaredAt: string;
    /** Since when the person had no connection: the issue of the ticket they marked with. */
    ticketIssuedAt: string;
    /** «Not before»: only with a QR. */
    windowStart: string | null;
    receivedAt: string;
    /** The phone's own clock when it delivered: a hint, never proof; null when it did not come. */
    phoneClockAt: string | null;
    /** The kind of key that signed it (`passkey` or `device_key`), never which. */
    signer: string;
    /** What the person wrote: only for whoever manages attendance (it may be medical). */
    justification: string | null;
    /** The time the dialog of «Es incorrecta» proposes: the declared one when it differs from the counted one. */
    proposedAt: string;
};

/** A row of the tab «No aceptadas»: a delivery kept as rejected, read-only. */
export type RejectedOfflineRow = {
    id: string;
    person: { name: string; jobTitle: string };
    type: string;
    declaredAt: string;
    reason: string | null;
    receivedAt: string;
};

type QueueProps = {
    counts: CorrectionCounts;
    canResolve: boolean;
};

/** What the page of Correcciones receives: by the tab it is in, the requests or the marks made without a connection. */
export type CorrectionsProps =
    | (QueueProps & {
          status: CorrectionStatus;
          requests: Paginated<CorrectionRow>;
          filters: { q: string };
          selectedId: string | null;
          detail: CorrectionDetail | null;
      })
    | (QueueProps & {
          status: 'offline';
          offlineMarks: Paginated<OfflineMarkRow>;
          filters: { q: string; flags: string };
          selectedId: string | null;
          detail: OfflineMarkDetail | null;
      })
    | (QueueProps & {
          status: 'not_accepted';
          offlineMarks: Paginated<RejectedOfflineRow>;
          filters: { q: string; flags: string };
          selectedId: null;
          detail: null;
      });
