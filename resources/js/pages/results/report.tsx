import { Head, setLayoutProps } from '@inertiajs/react';
import ReportDetailsDialog from '@/components/results/report-details-dialog';
import ReportDocument from '@/components/results/report-document';
import ReportPending from '@/components/results/report-pending';
import ReportToolbar from '@/components/results/report-toolbar';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { resultsTrail } from '@/lib/results';
import type {
    NomReport,
    Paginated,
    ReportForm,
    ReportShareRow,
    RiskLevelInfo,
    ShareDurationOption,
} from '@/types';

export default function Report({
    campaignId,
    report,
    levels,
    form,
    durations,
    shares,
    printUrl,
}: {
    campaignId: string;
    report: NomReport;
    levels: RiskLevelInfo[];
    canEdit: boolean;
    form: ReportForm | null;
    durations: ShareDurationOption[] | null;
    shares: Paginated<ReportShareRow> | null;
    printUrl: string;
}) {
    const tenantSlug = useTenantSlug();
    setLayoutProps({
        breadcrumbs: resultsTrail(
            tenantSlug,
            { id: campaignId, workCenter: report.center.name },
            'Informe 7.7',
        ),
    });

    return (
        <>
            <Head title={`Informe · ${report.center.name}`} />
            <ReportToolbar
                route={{ tenantSlug, campaignId }}
                printUrl={printUrl}
                visible={report.results.visible}
                complete={report.complete}
                form={form}
                sharing={
                    durations === null || shares === null
                        ? null
                        : { durations, shares }
                }
            />
            <div className="flex w-full max-w-[1120px] flex-col gap-12 px-4 pt-6 pb-24 md:px-10 print:p-0">
                <ReportPending report={report}>
                    {form === null ? (
                        <span className="text-sm">
                            Quien gestiona las evaluaciones puede completarlos.
                        </span>
                    ) : (
                        <ReportDetailsDialog
                            campaignId={campaignId}
                            form={form}
                            complete={false}
                        />
                    )}
                </ReportPending>
                <ReportDocument report={report} levels={levels} />
            </div>
        </>
    );
}
