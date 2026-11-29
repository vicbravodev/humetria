import CountTabs from '@/components/humetria/count-tabs';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { index } from '@/routes/tenant/campaigns';
import type { CampaignsTab } from '@/types';

/**
 * The lists of NOM-035, each with how many it holds: the work centers, the default, the Guía I by event in course and the
 * closed evaluations. A list with nothing yet has no tab; with the centers alone there are no tabs at all.
 */
export default function CampaignsTabs({
    tab,
    counts,
}: {
    tab: CampaignsTab;
    counts: Record<CampaignsTab, number>;
}) {
    const tenantSlug = useTenantSlug();
    const href = (next: CampaignsTab) =>
        index.url(
            tenantSlug,
            next === 'centers' ? {} : { query: { tab: next } },
        );
    const all: { key: CampaignsTab; label: string }[] = [
        { key: 'centers', label: 'Centros de trabajo' },
        { key: 'events', label: 'Guía I por acontecimiento' },
        { key: 'history', label: 'Historial' },
    ];
    const tabs = all.filter(({ key }) => key === 'centers' || counts[key] > 0);

    if (tabs.length === 1) {
        return null;
    }

    return (
        <div>
            <CountTabs
                label="Evaluaciones de NOM-035"
                tabs={tabs.map(({ key, label }) => ({
                    label,
                    count: counts[key],
                    href: href(key),
                    active: tab === key,
                }))}
            />
        </div>
    );
}
