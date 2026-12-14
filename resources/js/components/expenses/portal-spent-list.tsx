import { useState } from 'react';
import type { ReactNode } from 'react';
import LineVerdict from '@/components/expenses/line-verdict';
import PortalLineSheet from '@/components/expenses/portal-line-sheet';
import ReviewAmount from '@/components/expenses/review-amount';
import GroupHeading from '@/components/humetria/group-heading';
import GroupedList from '@/components/humetria/grouped-list';
import ListRow from '@/components/humetria/list-row';
import { Badge } from '@/components/ui/badge';
import { companyPaid } from '@/lib/expenses/paid-with';
import { shortDate } from '@/lib/leave/format';
import { file } from '@/routes/portal/expenses/lines';
import type { PortalExpenseLine } from '@/types';

/** «12 nov · Fiesta Inn»: the day of a line and what it was (or who issued its invoice). */
function metaOf(line: PortalExpenseLine): string {
    const what = line.description ?? line.invoice?.issuer ?? null;

    return [line.spentOn === null ? null : shortDate(line.spentOn), what]
        .filter((part) => part !== null)
        .join(' · ');
}

/** «Pagado con: Tarjeta de la empresa», on a line of its own so it is read whole; nothing when it was their money. */
function noteOf(line: PortalExpenseLine): string | undefined {
    const paid = companyPaid(line.paidWith);

    return paid === null ? undefined : `Pagado con: ${paid}`;
}

/**
 * The expenses of a request in one grouped list (lienzo PortalComprobar, «Sus gastos»), each with what accounting said of
 * it, or that it waits (`pendingLabel`), and what still waits for its receipt; a row opens all of it in a sheet, with what
 * can be done with it (`actions`, which may close it).
 */
export default function PortalSpentList({
    id,
    title,
    slug,
    requestId,
    lines,
    pendingLabel,
    actions,
}: {
    id: string;
    /** Its heading; none when what holds it already says it. */
    title?: string;
    slug: string;
    requestId: string;
    lines: PortalExpenseLine[];
    pendingLabel: string | null;
    actions?: (line: PortalExpenseLine, close: () => void) => ReactNode;
}) {
    const [open, setOpen] = useState<string | null>(null);

    if (lines.length === 0) {
        return null;
    }

    return (
        <section
            {...(title === undefined ? { id } : { 'aria-labelledby': id })}
            className="grid gap-3"
        >
            {title !== undefined && (
                <GroupHeading id={id}>{title}</GroupHeading>
            )}
            <GroupedList>
                {lines.map((line) => (
                    <ListRow
                        key={line.id}
                        title={line.category}
                        badge={
                            <>
                                {line.status === 'pending' &&
                                line.phase === 'actual' &&
                                pendingLabel !== null ? (
                                    <Badge variant="secondary">
                                        {pendingLabel}
                                    </Badge>
                                ) : (
                                    <LineVerdict line={line} />
                                )}
                                {line.exceedsPolicy && (
                                    <Badge variant="warning">
                                        Excede la política
                                    </Badge>
                                )}
                                {line.phase === 'actual' &&
                                    line.receipts.length === 0 && (
                                        <Badge variant="warning">
                                            Falta comprobante
                                        </Badge>
                                    )}
                            </>
                        }
                        meta={metaOf(line)}
                        note={noteOf(line)}
                        value={<ReviewAmount amount={line.amount} />}
                        onSelect={() => setOpen(line.id)}
                    />
                ))}
            </GroupedList>
            <PortalLineSheet
                line={lines.find((line) => line.id === open) ?? null}
                onClose={() => setOpen(null)}
                href={(line, kind) =>
                    file.url(
                        { tenant: slug, request: requestId, line: line.id },
                        { query: { kind } },
                    )
                }
            >
                {actions && ((line) => actions(line, () => setOpen(null)))}
            </PortalLineSheet>
        </section>
    );
}
