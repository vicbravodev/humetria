import CountTabs from '@/components/humetria/count-tabs';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { settingsTabs } from '@/lib/recruitment/settings-labels';
import { show } from '@/routes/tenant/recruitment/settings';
import type { RecruitmentSettingsTab } from '@/types';

/** The tabs of the settings, each a link to its page, with what each counts. */
export default function SettingsTabs({
    tab,
    catalogEntries,
    emails,
    hiringManagers,
}: {
    tab: RecruitmentSettingsTab;
    catalogEntries: number;
    emails: number;
    hiringManagers: number;
}) {
    const tenantSlug = useTenantSlug();

    return (
        <div>
            <CountTabs
                label="Secciones de los ajustes"
                tabs={settingsTabs(catalogEntries, emails, hiringManagers).map(
                    (item) => ({
                        label: item.label,
                        count: item.count,
                        href: show.url(tenantSlug, {
                            query: { tab: item.key },
                        }),
                        active: tab === item.key,
                    }),
                )}
            />
        </div>
    );
}
