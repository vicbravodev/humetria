import CountTabs from '@/components/humetria/count-tabs';
import SearchField from '@/components/humetria/search-field';
import { usePrivacyFilters } from '@/hooks/use-privacy-filters';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { PRIVACY_TABS, privacyQuery } from '@/lib/recruitment/privacy';
import { index } from '@/routes/tenant/recruitment/privacy';
import type { PrivacyTab } from '@/types';

/** A search by name or email on one side; the requests, the answered ones and the blocked, with how many, on the other. */
export default function PrivacyToolbar({
    filters,
    counts,
}: {
    filters: { q: string; tab: PrivacyTab };
    counts: Record<PrivacyTab, number>;
}) {
    const tenantSlug = useTenantSlug();
    const { text, type } = usePrivacyFilters(tenantSlug, filters);

    return (
        <div className="flex flex-wrap items-center justify-between gap-4">
            {filters.tab !== 'blocked' && (
                <div role="search" className="flex-[1_1_260px] sm:max-w-80">
                    <SearchField
                        label="Buscar por nombre o correo"
                        value={text}
                        onChange={type}
                    />
                </div>
            )}
            <CountTabs
                label="Privacidad de candidatos"
                byAction
                tabs={PRIVACY_TABS.map(({ tab, label, needsAction }) => ({
                    label,
                    count: counts[tab],
                    active: filters.tab === tab,
                    needsAction,
                    href: index.url(tenantSlug, {
                        query: privacyQuery({ ...filters, tab }),
                    }),
                }))}
            />
        </div>
    );
}
