import ChosenChip from '@/components/humetria/chosen-chip';
import CountTabs from '@/components/humetria/count-tabs';
import SearchField from '@/components/humetria/search-field';
import { useQueryFilters } from '@/hooks/use-query-filters';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { requestsQuery } from '@/lib/organization/signup-requests';
import { index } from '@/routes/tenant/employees/signup-requests';
import type {
    SignupRequestCounts,
    SignupRequestFilters,
    SignupRequestTab,
} from '@/types';

const TABS: { tab: SignupRequestTab; label: string; needsAction?: true }[] = [
    { tab: 'pending', label: 'Por revisar', needsAction: true },
    { tab: 'repeated', label: 'Repetidas' },
    { tab: 'approved', label: 'Aprobadas' },
    { tab: 'rejected', label: 'Rechazadas' },
];

/**
 * The tabs of the inbox with their counts, the search by name, mobile or email, and the link it is narrowed to, which RH
 * can take out. The search stays when the tab changes; the link too.
 */
export default function SignupRequestsToolbar({
    filters,
    counts,
}: {
    filters: SignupRequestFilters;
    counts: SignupRequestCounts;
}) {
    const tenantSlug = useTenantSlug();
    const link = filters.link?.value ?? '';
    const { text, type, filter } = useQueryFilters(
        index.url(tenantSlug),
        { tab: filters.tab, q: filters.q, link },
        requestsQuery,
    );

    return (
        <div className="flex flex-col gap-4">
            <div className="flex flex-wrap items-center justify-between gap-4">
                <CountTabs
                    label="Estado de las solicitudes"
                    tabs={TABS.map((tab) => ({
                        label: tab.label,
                        count: counts[tab.tab],
                        needsAction: tab.needsAction,
                        href: index(tenantSlug, {
                            query: requestsQuery({
                                tab: tab.tab,
                                q: filters.q,
                                link,
                            }),
                        }),
                        active: filters.tab === tab.tab,
                    }))}
                />
                <SearchField
                    label="Buscar por nombre, celular o correo"
                    value={text}
                    onChange={type}
                    className="w-full sm:max-w-[320px]"
                />
            </div>
            {filters.link !== null && (
                <ul aria-label="Filtro" className="flex flex-wrap gap-2">
                    <ChosenChip
                        label={`Enlace de ${filters.link.label}`}
                        removeLabel="Quitar el filtro del enlace"
                        onRemove={() => filter({ link: '' })}
                    />
                </ul>
            )}
        </div>
    );
}
