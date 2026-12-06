import type { AttentionInput } from '@/lib/attendance/attention';

/** A week where nothing waits for RH. */
export const none: AttentionInput = {
    week: '2026-11-02',
    over: true,
    center: '',
    counts: {
        all: 6,
        pending: 0,
        disputed: 0,
        confirmed: 6,
        away: 0,
        at_risk: 0,
    },
    pendingCorrections: 0,
    lastClosed: null,
    offlineNeedsReview: 0,
    centersWithoutZones: 0,
    internalCapExceeded: 0,
    findings: [],
    setup: { done: 4, total: 4, daysLeft: 30 },
};
