import { Head, setLayoutProps } from '@inertiajs/react';
import CountTabs from '@/components/humetria/count-tabs';
import PageHeader from '@/components/humetria/page-header';
import PendingTable from '@/components/tenancy/pending-table';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { pendingTabs } from '@/lib/pending';
import { index } from '@/routes/tenant/pending';
import type { PendingProps } from '@/types';

/** Pendientes: what waits for the person's answer in every tool, in one list, each row leading to where it is resolved. */
export default function Pending({ items, counts, tool }: PendingProps) {
    const tenantSlug = useTenantSlug();
    setLayoutProps({ breadcrumbs: [{ title: 'Pendientes' }] });

    return (
        <>
            <Head title="Pendientes" />
            <div className="flex w-full flex-col gap-8 px-4 py-6 md:px-10 md:py-8">
                <PageHeader
                    title="Pendientes"
                    description="Lo que espera tu respuesta, de todas las herramientas, en un solo lugar."
                />
                <CountTabs
                    label="Pendientes por herramienta"
                    prefetch
                    tabs={pendingTabs(counts, tool).map((tab) => ({
                        label: tab.label,
                        count: tab.count,
                        href: index(tenantSlug, {
                            query: tab.tool === null ? {} : { tool: tab.tool },
                        }),
                        active: tab.active,
                    }))}
                />
                <PendingTable items={items} />
            </div>
        </>
    );
}
