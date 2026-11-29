import { Head, setLayoutProps } from '@inertiajs/react';
import { Factory } from 'lucide-react';
import PageHeader from '@/components/humetria/page-header';
import AgreementsTable from '@/components/seating/agreements-table';
import MeasureForm from '@/components/seating/measure-form';
import MeasuresBoard from '@/components/seating/measures-board';
import MeasuresRuleLine from '@/components/seating/measures-rule-line';
import PlanTabs from '@/components/seating/plan-tabs';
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

/** A center's plan of measures and pauses: it opens on the measures; the pause agreements are the other tab. */
export default function SeatingPlan({
    workCenter,
    tab,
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
    tab: 'measures' | 'agreements';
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
    const register = canManage ? (
        <MeasureForm
            workCenterId={workCenter.id}
            editing={null}
            kinds={kinds}
            statuses={statuses}
            owners={owners}
        />
    ) : null;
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
                    {register}
                </PageHeader>
                <MeasuresRuleLine rule={measuresRule} />
                <PlanTabs
                    workCenterId={workCenter.id}
                    tab={tab}
                    measures={measures.total}
                    agreements={agreements.total}
                />
                {tab === 'measures' && (
                    <MeasuresBoard
                        workCenterId={workCenter.id}
                        measures={measures}
                        canManage={canManage}
                        register={register}
                    />
                )}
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
                {tab === 'agreements' && (
                    <AgreementsTable
                        agreements={agreements}
                        missing={withoutAgreement}
                        workCenterId={workCenter.id}
                        canManage={canManage}
                    />
                )}
            </div>
        </>
    );
}
