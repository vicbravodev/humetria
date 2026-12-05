import { Head } from '@inertiajs/react';
import PrintButton from '@/components/humetria/print-button';
import PortalStatementAction from '@/components/leave/portal-statement-action';
import StatementSheet from '@/components/leave/statement-sheet';
import WorkerFrame from '@/components/worker-frame';
import { show } from '@/routes/portal/vacations';
import type { StatementActa, StatementSheetData } from '@/types';

/**
 * The annual statement of one period in the person's portal, in usted: to read, to print and to sign (or, without a key, to
 * confirm) they received it.
 */
export default function LeavePortalStatement({
    slug,
    company,
    statement,
    sheet,
    printUrl,
    hasKey,
    signUrl,
    acta,
}: {
    slug: string;
    company: string;
    statement: { id: string };
    sheet: StatementSheetData;
    printUrl: string;
    /** Whether the person has a key in use: with one, the statement is signed (spec «Firma por documento» §7). */
    hasKey: boolean;
    /** Where the statement is signed; null once received. */
    signUrl: string | null;
    /** The acta of the signed statement; null for a confirmation without a signature or none yet. */
    acta: StatementActa | null;
}) {
    return (
        <WorkerFrame company={company} back={show.url(slug)}>
            <Head title="Constancia de vacaciones" />
            <div className="flex w-full flex-col gap-6">
                <div className="flex justify-end print:hidden">
                    <PrintButton variant="outline" href={printUrl} />
                </div>
                <StatementSheet sheet={sheet} signedLine={acta?.line ?? null} />
                <div className="flex flex-col gap-2 print:hidden">
                    <PortalStatementAction
                        slug={slug}
                        statementId={statement.id}
                        acknowledgedOn={sheet.acknowledgedOn}
                        hasKey={hasKey}
                        signUrl={signUrl}
                        actaUrl={acta?.url ?? null}
                    />
                </div>
            </div>
        </WorkerFrame>
    );
}
