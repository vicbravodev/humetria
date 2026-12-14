import PortalOverrunField from '@/components/expenses/portal-overrun-field';
import { noInvoiceText } from '@/lib/expenses/no-invoice';
import { overrunsPolicy } from '@/lib/expenses/overrun';
import type { PortalPolicy } from '@/types';

/**
 * What the person's policy says of a line as it is typed (C-17): without invoice, what it takes (`tellsCaps`); and why it
 * goes past it, asked as soon as what is typed does, or once the server said so, unless it is asked later (`asksWhy`, an
 * expense kept to ask for later or without its receipt yet: P14). The request's other lines without invoice count as
 * `restCents`.
 */
export default function PortalLinePolicy({
    index,
    line,
    policy,
    restCents,
    error,
    tellsCaps = false,
    asksWhy = true,
}: {
    index: number;
    line: { categoryId: string; amount: string; withoutInvoice: boolean };
    policy: PortalPolicy;
    restCents: number;
    error: string | undefined;
    tellsCaps?: boolean;
    asksWhy?: boolean;
}) {
    const caps =
        tellsCaps && line.withoutInvoice && policy.noInvoice !== null
            ? noInvoiceText(policy.noInvoice)
            : null;

    return (
        <>
            {caps !== null && (
                <p className="text-meta text-muted-foreground">{caps}</p>
            )}
            {(error !== undefined ||
                (asksWhy && overrunsPolicy(line, policy, restCents))) && (
                <PortalOverrunField index={index} error={error} />
            )}
        </>
    );
}
