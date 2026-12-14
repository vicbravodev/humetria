import { Link } from '@inertiajs/react';
import { X } from 'lucide-react';
import InvoiceLookupDialog from '@/components/expenses/invoice-lookup-dialog';
import CountTabs from '@/components/humetria/count-tabs';
import SearchField from '@/components/humetria/search-field';
import { Button } from '@/components/ui/button';
import { useQueryFilters } from '@/hooks/use-query-filters';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { EXPENSE_QUEUE_TABS, expenseQueueQuery } from '@/lib/expenses/queue';
import { index } from '@/routes/tenant/expenses/requests';
import type { ExpenseQueueTab } from '@/types';

/**
 * Narrows the requests: a tab per state with how many it holds, a search by the name of who asked, and the work center
 * they came narrowed to (from Ajustes), which can be taken away. Accounting, or the owner who holds it, also looks an
 * invoice up by its folio from here.
 */
export default function RequestsToolbar({
    filters,
    center,
    counts,
    canFindInvoice,
}: {
    filters: { tab: ExpenseQueueTab; q: string; center: string };
    center: { value: string; label: string } | null;
    counts: Record<ExpenseQueueTab, number>;
    canFindInvoice: boolean;
}) {
    const tenantSlug = useTenantSlug();
    const { text, type } = useQueryFilters(
        index.url(tenantSlug),
        filters,
        expenseQueueQuery,
    );

    return (
        <div className="flex flex-wrap items-center justify-between gap-4">
            <div className="flex w-full flex-wrap items-center gap-2 sm:w-auto">
                <SearchField
                    label="Buscar por nombre"
                    value={text}
                    onChange={type}
                    className="w-full sm:w-[320px]"
                />
                {center !== null && (
                    <Button variant="outline" size="sm" asChild>
                        <Link
                            href={index.url(tenantSlug, {
                                query: expenseQueueQuery({
                                    ...filters,
                                    center: '',
                                }),
                            })}
                            aria-label={`Quitar el filtro del centro ${center.label}`}
                        >
                            {center.label}
                            <X aria-hidden />
                        </Link>
                    </Button>
                )}
                {canFindInvoice && <InvoiceLookupDialog />}
            </div>
            <CountTabs
                label="Estado de las solicitudes"
                tabs={EXPENSE_QUEUE_TABS.map(({ tab, label }) => ({
                    label,
                    count: counts[tab],
                    active: filters.tab === tab,
                    href: index.url(tenantSlug, {
                        query: expenseQueueQuery({ ...filters, tab }),
                    }),
                }))}
            />
        </div>
    );
}
