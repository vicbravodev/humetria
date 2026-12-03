import { Head, setLayoutProps } from '@inertiajs/react';
import { Factory } from 'lucide-react';
import PageHeader from '@/components/humetria/page-header';
import PrintButton from '@/components/humetria/print-button';
import RegulationBody from '@/components/seating/regulation-body';
import RegulationEmpty from '@/components/seating/regulation-empty';
import RegulationNotice from '@/components/seating/regulation-notice';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { seatingCrumbs } from '@/lib/seating/crumbs';
import type { RegulationRecord } from '@/types';

export default function SeatingRegulation({
    workCenter,
    regulation,
    notice,
    canManage,
    printUrl,
}: {
    workCenter: { id: string; name: string };
    regulation: RegulationRecord | null;
    notice: string;
    canManage: boolean;
    /** The address of its printed document; null while there is no regulation. */
    printUrl: string | null;
}) {
    const tenantSlug = useTenantSlug();
    setLayoutProps({
        breadcrumbs: seatingCrumbs(tenantSlug, workCenter, {
            title: 'Reglamento interior',
        }),
    });

    return (
        <>
            <Head title={`Reglamento interior · ${workCenter.name}`} />
            <div className="flex w-full max-w-[880px] flex-col gap-8 px-4 py-6 md:px-10 md:py-8">
                <PageHeader
                    title="Reglamento interior"
                    description="Lo que dice sobre trabajar de pie: factores de riesgo, pausas y dónde están los asientos."
                    facts={[{ icon: Factory, text: workCenter.name }]}
                >
                    {printUrl !== null && (
                        <PrintButton variant="outline" href={printUrl} />
                    )}
                </PageHeader>
                <RegulationNotice text={notice} />
                {regulation === null ? (
                    <RegulationEmpty
                        workCenterId={workCenter.id}
                        canManage={canManage}
                    />
                ) : (
                    <RegulationBody
                        workCenterId={workCenter.id}
                        regulation={regulation}
                        canManage={canManage}
                    />
                )}
            </div>
        </>
    );
}
