import { Head, setLayoutProps } from '@inertiajs/react';
import { Receipt } from 'lucide-react';
import EmptyState from '@/components/humetria/empty-state';
import PageHeader from '@/components/humetria/page-header';

/** RH's overview of Gastos: anticipos y reembolsos. Nothing to show yet. */
export default function ExpensesIndex() {
    setLayoutProps({
        breadcrumbs: [{ title: 'Ordena tu operación' }, { title: 'Gastos' }],
    });

    return (
        <>
            <Head title="Gastos" />
            <div className="flex w-full flex-col gap-8 px-4 py-6 md:px-10 md:pt-8 md:pb-16">
                <PageHeader
                    title="Gastos"
                    description="Anticipos y reembolsos de tu gente."
                />
                <EmptyState icon={Receipt} title="Aún no hay solicitudes">
                    Aquí verás los anticipos y reembolsos que pida tu gente.
                </EmptyState>
            </div>
        </>
    );
}
