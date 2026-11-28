import CountTabs from '@/components/humetria/count-tabs';
import SearchField from '@/components/humetria/search-field';
import { useOnboardingFilters } from '@/hooks/use-onboarding-filters';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import {
    ONBOARDING_TABS,
    onboardingQuery,
} from '@/lib/hiring/onboarding-files';
import { index } from '@/routes/tenant/onboarding';
import type { OnboardingTab } from '@/types';

/** Narrows «Ingresos»: a search by name on one side, a tab per state with how many it holds on the other. */
export default function OnboardingToolbar({
    filters,
    counts,
}: {
    filters: { q: string; tab: OnboardingTab };
    counts: Record<OnboardingTab, number>;
}) {
    const tenantSlug = useTenantSlug();
    const { text, type } = useOnboardingFilters(tenantSlug, filters);

    return (
        <div className="flex flex-wrap items-center justify-between gap-4">
            <div role="search" className="flex-[1_1_260px] sm:max-w-80">
                <SearchField
                    label="Buscar por nombre"
                    value={text}
                    onChange={type}
                />
            </div>
            <CountTabs
                label="Estado de los ingresos"
                byAction
                tabs={ONBOARDING_TABS.map(({ tab, label, needsAction }) => ({
                    label,
                    count: counts[tab],
                    active: filters.tab === tab,
                    needsAction,
                    href: index.url(tenantSlug, {
                        query: onboardingQuery({ ...filters, tab }),
                    }),
                }))}
            />
        </div>
    );
}
