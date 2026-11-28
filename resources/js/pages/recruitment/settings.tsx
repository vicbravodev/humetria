import { Head, setLayoutProps, usePage } from '@inertiajs/react';
import CountTabs from '@/components/humetria/count-tabs';
import PageHeader from '@/components/humetria/page-header';
import ReadOnlyNotice from '@/components/humetria/read-only-notice';
import SettingsCareers from '@/components/recruitment/settings-careers';
import SettingsCatalogs from '@/components/recruitment/settings-catalogs';
import SettingsEmails from '@/components/recruitment/settings-emails';
import SettingsGeneral from '@/components/recruitment/settings-general';
import SettingsProcess from '@/components/recruitment/settings-process';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { settingsTabs } from '@/lib/recruitment/settings-labels';
import { recruitmentTrail } from '@/lib/recruitment/trail';
import { show } from '@/routes/tenant/recruitment/settings';
import type {
    CareersContent,
    CareersLocationRow,
    CareersPhoto,
    Paginated,
    RecruitmentCatalogEntry,
    RecruitmentEmailTemplate,
    RecruitmentPipeline,
    RecruitmentSettingsData,
    RecruitmentSettingsTab,
    RecruitmentStageType,
} from '@/types';

/**
 * What the company adjusts of Reclutamiento, by tab: the general settings, the catalogs, the emails to the candidates and
 * the default pipeline and the content of the careers page. Whoever sees recruitment reads it all.
 */
export default function RecruitmentSettings({
    tab,
    counts,
    settings,
    reasons,
    sources,
    emails,
    pipeline,
    stageTypes,
    careers,
    careersPhotos,
    careersLocations,
    canManage,
    aiAvailable,
}: {
    tab: RecruitmentSettingsTab;
    counts: { reasons: number; sources: number };
    settings: RecruitmentSettingsData;
    reasons: Paginated<RecruitmentCatalogEntry>;
    sources: Paginated<RecruitmentCatalogEntry>;
    emails: RecruitmentEmailTemplate[];
    pipeline: RecruitmentPipeline;
    stageTypes: { value: RecruitmentStageType; label: string }[];
    careers: CareersContent;
    careersPhotos: CareersPhoto[];
    careersLocations: Paginated<CareersLocationRow>;
    canManage: boolean;
    aiAvailable: boolean;
}) {
    const tenantSlug = useTenantSlug();
    const company = usePage().props.tenant?.trade_name ?? 'tu empresa';
    const link = (next: RecruitmentSettingsTab) =>
        show.url(tenantSlug, { query: { tab: next } });
    const tabs = settingsTabs(counts.reasons + counts.sources, emails.length);

    setLayoutProps({ breadcrumbs: recruitmentTrail('Ajustes') });

    return (
        <>
            <Head title="Ajustes de reclutamiento" />
            <div className="flex w-full flex-col gap-8 px-4 py-6 md:px-10 md:pt-8 md:pb-16">
                <PageHeader
                    caption="Reclutamiento"
                    title="Ajustes de reclutamiento"
                    description={`Lo que vale para todas las vacantes de ${company}.`}
                />
                {!canManage && <ReadOnlyNotice />}
                <div>
                    <CountTabs
                        label="Secciones de los ajustes"
                        tabs={tabs.map((item) => ({
                            label: item.label,
                            count: item.count,
                            href: link(item.key),
                            active: tab === item.key,
                        }))}
                    />
                </div>
                {tab === 'general' && (
                    <SettingsGeneral
                        settings={settings}
                        aiAvailable={aiAvailable}
                        canManage={canManage}
                    />
                )}
                {tab === 'catalogs' && (
                    <SettingsCatalogs
                        reasons={reasons}
                        sources={sources}
                        canManage={canManage}
                    />
                )}
                {tab === 'emails' && (
                    <SettingsEmails emails={emails} canManage={canManage} />
                )}
                {tab === 'process' && (
                    <SettingsProcess
                        pipeline={pipeline}
                        stageTypes={stageTypes}
                        canManage={canManage}
                    />
                )}
                {tab === 'careers' && (
                    <SettingsCareers
                        content={careers}
                        photos={careersPhotos}
                        locations={careersLocations}
                        canManage={canManage}
                    />
                )}
            </div>
        </>
    );
}
