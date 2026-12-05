import { Link } from '@inertiajs/react';
import RecordStatementAck from '@/components/leave/record-statement-ack';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { dateSpan } from '@/lib/leave/format';
import { show } from '@/routes/tenant/vacations/statements';
import type { LeaveRecordStatement } from '@/types';

/**
 * The annual statements (art. 81) of the person: when each was issued and whether they confirmed they received it, signed or
 * not.
 */
export default function RecordStatements({
    statements,
}: {
    statements: LeaveRecordStatement[];
}) {
    const tenantSlug = useTenantSlug();

    return (
        <ul className="flex flex-col divide-y card">
            {statements.map((statement) => (
                <li
                    key={statement.id}
                    className="flex flex-wrap items-center justify-between gap-3 p-5"
                >
                    <div className="min-w-0">
                        <Link
                            href={show.url({
                                tenant: tenantSlug,
                                statement: statement.id,
                            })}
                            className="touch-hit flex items-center font-medium text-primary hover:underline"
                        >
                            Constancia del periodo {statement.year}
                        </Link>
                        <p className="text-meta text-muted-foreground">
                            Emitida el{' '}
                            {dateSpan(statement.issuedOn, statement.issuedOn)}
                        </p>
                    </div>
                    <RecordStatementAck
                        acknowledgedOn={statement.acknowledgedOn}
                        ackLabel={statement.ackLabel}
                        actaUrl={statement.actaUrl}
                    />
                </li>
            ))}
        </ul>
    );
}
