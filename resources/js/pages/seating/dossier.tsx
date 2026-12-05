import { Head, setLayoutProps } from '@inertiajs/react';
import PrintLetterhead from '@/components/print-letterhead';
import { shortDate } from '@/lib/calendar-date';
import DossierExtras from '@/components/seating/dossier-extras';
import DossierHeaderBlock from '@/components/seating/dossier-header';
import DossierSection from '@/components/seating/dossier-section';
import DossierToolbar from '@/components/seating/dossier-toolbar';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { seatingCrumbs } from '@/lib/seating/crumbs';
import type {
    DossierLink,
    SeatingDossierDocument,
    SeatingDossierHeader,
    SeatingDossierRow,
} from '@/types';

/** The printable dossier of a center: one section per requirement with what exists or «Falta», then what stays in the app. */
export default function SeatingDossier({
    workCenterId,
    header,
    rows,
    levels,
    signatures,
    documents,
    links,
    fineNote,
    printUrl,
}: {
    workCenterId: string;
    header: SeatingDossierHeader;
    rows: SeatingDossierRow[];
    levels: { low: number; medium: number; high: number };
    signatures: string | null;
    documents: SeatingDossierDocument[];
    links: DossierLink[];
    fineNote: string;
    printUrl: string;
}) {
    const tenantSlug = useTenantSlug();
    setLayoutProps({
        breadcrumbs: seatingCrumbs(
            tenantSlug,
            { id: workCenterId, name: header.workCenter },
            { title: 'Expediente' },
        ),
    });

    return (
        <>
            <Head title={`Expediente Ley Silla · ${header.workCenter}`} />
            <div className="flex w-full max-w-[960px] flex-col gap-8 px-4 py-6 [page:dossier] md:px-10 md:py-8 print:max-w-none print:p-0">
                <DossierToolbar
                    workCenterId={workCenterId}
                    printUrl={printUrl}
                />
                <PrintLetterhead
                    center={header.workCenter}
                    issued={shortDate(header.generatedOn)}
                />
                <DossierHeaderBlock header={header} />
                {rows.map((row) => (
                    <DossierSection key={row.key} row={row} />
                ))}
                <DossierExtras
                    workCenterId={workCenterId}
                    levels={levels}
                    signatures={signatures}
                    documents={documents}
                    links={links}
                    fineNote={fineNote}
                />
            </div>
        </>
    );
}
