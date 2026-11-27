import { Head, setLayoutProps } from '@inertiajs/react';
import CountTabs from '@/components/humetria/count-tabs';
import PageHeader from '@/components/humetria/page-header';
import ApproversTable from '@/components/expenses/approvers-table';
import CentersTable from '@/components/expenses/centers-table';
import RulesCard from '@/components/expenses/rules-card';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { expensesTrail } from '@/lib/expenses/trail';
import { show } from '@/routes/tenant/expenses/settings';
import type {
    ExpenseApproverRow,
    ExpenseCenterRow,
    ExpenseSettingData,
    ExpenseSettingsTab,
    Paginated,
} from '@/types';

/** What whoever manages Gastos sets: the rules of the company, the centers where it is on and who approves for a person. */
export default function ExpenseSettings({
    tab,
    counts,
    setting,
    centers,
    approvers,
}: {
    tab: ExpenseSettingsTab;
    counts: { centers: number; approvers: number };
    setting: ExpenseSettingData;
    centers: Paginated<ExpenseCenterRow>;
    approvers: Paginated<ExpenseApproverRow>;
}) {
    const tenantSlug = useTenantSlug();
    const link = (next: ExpenseSettingsTab) =>
        show.url(tenantSlug, { query: { tab: next } });

    setLayoutProps({ breadcrumbs: expensesTrail(tenantSlug, 'Ajustes') });

    return (
        <>
            <Head title="Ajustes de gastos" />
            <div className="flex w-full flex-col gap-6 px-4 py-6 md:px-10 md:pt-8 md:pb-16">
                <PageHeader
                    caption="Gastos"
                    title="Ajustes"
                    description="Quién aprueba, en qué plazos y en qué centros de trabajo tu gente puede pedir anticipos y reembolsos."
                />
                <div>
                    <CountTabs
                        label="Secciones de los ajustes"
                        tabs={[
                            {
                                label: 'Reglas',
                                href: link('rules'),
                                active: tab === 'rules',
                            },
                            {
                                label: 'Centros activos',
                                count: counts.centers,
                                href: link('centers'),
                                active: tab === 'centers',
                            },
                            {
                                label: 'Aprobadores por persona',
                                count: counts.approvers,
                                href: link('approvers'),
                                active: tab === 'approvers',
                            },
                        ]}
                    />
                </div>
                {tab === 'rules' && <RulesCard setting={setting} />}
                {tab === 'centers' && <CentersTable centers={centers} />}
                {tab === 'approvers' && (
                    <ApproversTable approvers={approvers} />
                )}
            </div>
        </>
    );
}
