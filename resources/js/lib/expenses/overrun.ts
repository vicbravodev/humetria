import { centsOf } from '@/lib/mxn';
import { rawPesos } from '@/lib/pesos-input';
import type { PortalNoInvoice, PortalPolicy } from '@/types';

/** An amount as the form has it (typed with commas, or plain), in cents; null when it is not one yet. */
function typedCents(text: string | null | undefined): number | null {
    return text === null || text === undefined ? null : centsOf(rawPesos(text));
}

/**
 * Whether an expense as typed goes past the person's policy (C-17), the same the server marks: above the cap of its
 * category, or, without invoice, above the cap of one without invoice or taking its request past its cap without invoice
 * (`restCents` what the request already has without one). Past it, the portal asks why.
 */
export function overrunsPolicy(
    line: { categoryId: string; amount: string; withoutInvoice: boolean },
    policy: PortalPolicy,
    restCents: number,
): boolean {
    const amount = typedCents(line.amount);

    if (amount === null || amount <= 0) {
        return false;
    }

    const over = (cap: string | null | undefined, cents: number) => {
        const limit = typedCents(cap);

        return limit !== null && cents > limit;
    };

    return (
        over(policy.caps[line.categoryId], amount) ||
        (line.withoutInvoice &&
            (over(policy.noInvoice?.perExpense, amount) ||
                over(policy.noInvoice?.perRequest, restCents + amount)))
    );
}

/** What an advance being proven already has without invoice, read from what is left of its cap per request. */
export function usedWithoutInvoice(noInvoice: PortalNoInvoice | null): number {
    const cap = typedCents(noInvoice?.perRequest);
    const left = typedCents(noInvoice?.left);

    return cap === null || left === null ? 0 : cap - left;
}

/** What the lines of a new request before `index` add up without invoice, for its cap per request; what is not an amount yet, nothing. */
export function restWithoutInvoice(
    lines: { amount: string; withoutInvoice: boolean }[],
    index: number,
): number {
    return lines
        .slice(0, index)
        .reduce(
            (sum, line) =>
                sum +
                (line.withoutInvoice ? (typedCents(line.amount) ?? 0) : 0),
            0,
        );
}
