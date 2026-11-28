import { Head, setLayoutProps, usePage } from '@inertiajs/react';
import PageHeader from '@/components/humetria/page-header';
import ReadOnlyNotice from '@/components/humetria/read-only-notice';
import SettingsCareers from '@/components/recruitment/settings-careers';
import SettingsCatalogs from '@/components/recruitment/settings-catalogs';
import SettingsEmails from '@/components/recruitment/settings-emails';
import SettingsGeneral from '@/components/recruitment/settings-general';
import SettingsHiring from '@/components/recruitment/settings-hiring';
import SettingsProcess from '@/components/recruitment/settings-process';
import SettingsTabs from '@/components/recruitment/settings-tabs';
import { recruitmentTrail } from '@/lib/recruitment/trail';
import type {
    CareersContent,
    CareersLocationRow,
    CareersPhoto,
    HiringManagerRow,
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
 * the default pipeline, the people marked as hiring managers and the content of the careers page. Whoever sees recruitment reads it all.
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
    hiringManagers,
    canManage,
    aiAvailable,
}: {
    tab: RecruitmentSettingsTab;
    counts: { reasons: number; sources: number; hiringManagers: number };
    settings: RecruitmentSettingsData;
    reasons: Paginated<RecruitmentCatalogEntry>;
    sources: Paginated<RecruitmentCatalogEntry>;
    emails: RecruitmentEmailTemplate[];
    pipeline: RecruitmentPipeline;
    stageTypes: { value: RecruitmentStageType; label: string }[];
    careers: CareersContent;
    careersPhotos: CareersPhoto[];
    careersLocations: Paginated<CareersLocationRow>;
    hiringManagers: Paginated<HiringManagerRow>;
    canManage: boolean;
    aiAvailable: boolean;
}) {
    const company = usePage().props.tenant?.trade_name ?? 'tu empresa';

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
                <SettingsTabs
                    tab={tab}
                    catalogEntries={counts.reasons + counts.sources}
                    emails={emails.length}
                    hiringManagers={counts.hiringManagers}
                />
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
                {tab === 'hiring' && (
                    <SettingsHiring
                        managers={hiringManagers}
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
