import { Head, setLayoutProps } from '@inertiajs/react';
import { Factory } from 'lucide-react';
import PageHeader from '@/components/humetria/page-header';
import AgreementsTable from '@/components/seating/agreements-table';
import MeasureForm from '@/components/seating/measure-form';
import MeasuresBoard from '@/components/seating/measures-board';
import MeasuresRuleLine from '@/components/seating/measures-rule-line';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { seatingCrumbs } from '@/lib/seating/crumbs';
import type { MeasuresRule } from '@/lib/seating/plan';
import type {
    AgreementRow,
    MeasureEditing,
    MeasureRow,
    Paginated,
    SeatOption,
} from '@/types';

export default function SeatingPlan({
    workCenter,
    measures,
    measuresRule,
    agreements,
    withoutAgreement,
    editing,
    canManage,
    kinds,
    statuses,
    owners,
}: {
    workCenter: { id: string; name: string };
    measures: Paginated<MeasureRow>;
    measuresRule: MeasuresRule;
    agreements: Paginated<AgreementRow>;
    withoutAgreement: string[];
    editing: MeasureEditing | null;
    canManage: boolean;
    kinds: SeatOption[];
    statuses: SeatOption[];
    owners: SeatOption[];
}) {
    const tenantSlug = useTenantSlug();
    setLayoutProps({
        breadcrumbs: seatingCrumbs(tenantSlug, workCenter, {
            title: 'Plan',
        }),
    });

    return (
        <>
            <Head title={`Plan de medidas y pausas · ${workCenter.name}`} />
            <div className="flex w-full flex-col gap-8 px-4 py-6 md:px-10 md:py-8">
                <PageHeader
                    title="Plan de medidas y pausas"
                    description="Lo que haces por quien trabaja de pie. Nada se borra: una medida se cancela y queda en el historial."
                    facts={[{ icon: Factory, text: workCenter.name }]}
                >
                    {canManage && (
                        <MeasureForm
                            workCenterId={workCenter.id}
                            editing={null}
                            kinds={kinds}
                            statuses={statuses}
                            owners={owners}
                        />
                    )}
                </PageHeader>
                <MeasuresRuleLine rule={measuresRule} />
                <MeasuresBoard
                    workCenterId={workCenter.id}
                    measures={measures}
                    canManage={canManage}
                />
                {canManage && editing !== null && (
                    <MeasureForm
                        key={editing.id}
                        workCenterId={workCenter.id}
                        editing={editing}
                        kinds={kinds}
                        statuses={statuses}
                        owners={owners}
                    />
                )}
                <AgreementsTable
                    agreements={agreements}
                    missing={withoutAgreement}
                    workCenterId={workCenter.id}
                    canManage={canManage}
                />
            </div>
        </>
    );
}
