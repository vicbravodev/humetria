import type { PortalExpenseLine } from '@/types';

/** What was spent of an advance and still waits for its receipt («Falta comprobante»): its proof does not go without it. */
export function linesWithoutReceipt(
    lines: PortalExpenseLine[],
): PortalExpenseLine[] {
    return lines.filter(
        (line) => line.phase === 'actual' && line.receipts.length === 0,
    );
}

/**
 * What to ask why for when the proof is sent (P14): what was spent past the policy with its receipt and nobody said why
 * yet, and whatever the server says still misses it (`lines.{id}.overrun_reason`).
 */
export function reasonsAsked(
    lines: PortalExpenseLine[],
    errors: Partial<Record<string, string>>,
): PortalExpenseLine[] {
    return lines.filter(
        (line) =>
            line.phase === 'actual' &&
            (errors[`lines.${line.id}.overrun_reason`] !== undefined ||
                (line.exceedsPolicy &&
                    line.overrunReason === null &&
                    line.receipts.length > 0)),
    );
}
