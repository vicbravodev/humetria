/**
 * Whether a shared tablet has gone `idleMs` without a touch since `lastActivity` (both in milliseconds of the same clock): then it
 * forgets the person and asks for a badge again (spec «Firma por documento» §10: 60 s without use).
 */
export function idleDeadline(
    lastActivity: number,
    now: number,
    idleMs: number,
): boolean {
    return now - lastActivity >= idleMs;
}
