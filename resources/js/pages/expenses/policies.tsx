import { Head, setLayoutProps } from '@inertiajs/react';
import { Scale } from 'lucide-react';
import PageHeader from '@/components/humetria/page-header';
import PolicyAdd from '@/components/expenses/policy-add';
import PoliciesTable from '@/components/expenses/policies-table';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { expensesTrail } from '@/lib/expenses/trail';
import type {
    ExpensePolicyCategory,
    ExpensePolicyRow,
    Paginated,
} from '@/types';

/** The policies of expenses: the caps per line of each category and without invoice, by whom they go to. */
export default function ExpensePolicies({
    policies,
    categories,
}: {
    policies: Paginated<ExpensePolicyRow>;
    /** The categories in use, to cap each. */
    categories: ExpensePolicyCategory[];
}) {
    const tenantSlug = useTenantSlug();

    setLayoutProps({ breadcrumbs: expensesTrail(tenantSlug, 'Políticas') });

    return (
        <>
            <Head title="Políticas de gastos" />
            <div className="flex w-full flex-col gap-6 px-4 py-6 md:px-10 md:pt-8 md:pb-16">
                <PageHeader
                    caption="Gastos"
                    title="Políticas"
                    description="Los topes de cada partida por categoría y del gasto sin factura, para toda la empresa, un grupo de personal o un nivel de puesto."
                    facts={[
                        {
                            icon: Scale,
                            text: 'Gana la más específica: nivel, luego grupo, luego toda la empresa',
                        },
                    ]}
                >
                    <PolicyAdd categories={categories} />
                </PageHeader>
                <PoliciesTable policies={policies} categories={categories} />
            </div>
        </>
    );
}
