import { Head, setLayoutProps } from '@inertiajs/react';
import PrintLetterhead from '@/components/print-letterhead';
import { shortDate } from '@/lib/calendar-date';
import DossierHeaderBlock from '@/components/telework/dossier-header';
import DossierSection from '@/components/telework/dossier-section';
import DossierToolbar from '@/components/telework/dossier-toolbar';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import type {
    DossierChecklist,
    DossierCommittee,
    DossierDocument,
    DossierEquipment,
    DossierEvidence,
    DossierHeader,
    DossierNotices,
    DossierOverdue,
    DossierPerson,
    DossierRow,
    DossierTraining,
    DossierWorkplace,
} from '@/types';
import { teleworkCrumbs } from '@/lib/telework/crumbs';

/** The printable dossier of a center: one section per row of table 10.3, in order, with its evidence or «Falta». */
export default function Dossier({
    header,
    rows,
    signatures,
    ...data
}: {
    header: DossierHeader;
    rows: DossierRow[];
    roster: DossierPerson[];
    workplaces: DossierWorkplace[];
    checklist: DossierChecklist | null;
    documents: DossierDocument[];
    equipment: DossierEquipment[];
    trainings: DossierTraining[];
    overdue: DossierOverdue[];
    notices: DossierNotices;
    committee: DossierCommittee | null;
    evidence: DossierEvidence;
    workCenterId: string;
    printUrl: string;
    /** How the confirmations were signed, counted by level (spec «Firma por documento» §9); null while there are none. */
    signatures: string | null;
}) {
    const tenantSlug = useTenantSlug();
    setLayoutProps({
        breadcrumbs: teleworkCrumbs(
            tenantSlug,
            { id: data.workCenterId, name: header.workCenter },
            { title: 'Expediente' },
        ),
    });

    return (
        <>
            <Head title={`Expediente NOM-037 · ${header.workCenter}`} />
            <div className="flex w-full max-w-[960px] flex-col gap-8 px-4 py-6 [page:dossier] md:px-10 md:py-8 print:max-w-none print:p-0">
                <DossierToolbar
                    workCenterId={data.workCenterId}
                    printUrl={data.printUrl}
                />
                <PrintLetterhead
                    center={header.workCenter}
                    issued={shortDate(header.generatedOn)}
                />
                <DossierHeaderBlock header={header} />
                {rows.map((row) => (
                    <DossierSection key={row.numeral} row={row} data={data} />
                ))}
                {signatures !== null && (
                    <section
                        aria-label="Firmas"
                        className="flex break-inside-avoid flex-col gap-2 border-t pt-5"
                    >
                        <h2 className="text-card-title">Firmas</h2>
                        <p className="text-meta text-muted-foreground">
                            {signatures}
                        </p>
                    </section>
                )}
            </div>
        </>
    );
}
