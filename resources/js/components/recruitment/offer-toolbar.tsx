import CountTabs from '@/components/humetria/count-tabs';
import SearchField from '@/components/humetria/search-field';
import { useOfferFilters } from '@/hooks/use-offer-filters';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { OFFER_TABS, offerQuery } from '@/lib/recruitment/offers';
import { index } from '@/routes/tenant/recruitment/offers';
import type { OfferTab } from '@/types';

/** Narrows the offers: a search by candidate or vacancy on one side, a tab per state with how many it holds on the other. */
export default function OfferToolbar({
    filters,
    counts,
}: {
    filters: { q: string; tab: OfferTab };
    counts: Record<OfferTab, number>;
}) {
    const tenantSlug = useTenantSlug();
    const { text, type } = useOfferFilters(tenantSlug, filters);

    return (
        <div className="flex flex-wrap items-center justify-between gap-4">
            <div role="search" className="flex-[1_1_260px] sm:max-w-80">
                <SearchField
                    label="Buscar por candidato o vacante"
                    value={text}
                    onChange={type}
                />
            </div>
            <CountTabs
                label="Estado de las ofertas"
                byAction
                tabs={OFFER_TABS.map(({ tab, label, needsAction }) => ({
                    label,
                    count: counts[tab],
                    active: filters.tab === tab,
                    needsAction,
                    href: index.url(tenantSlug, {
                        query: offerQuery({ ...filters, tab }),
                    }),
                }))}
            />
        </div>
    );
}
