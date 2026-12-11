import { Head, setLayoutProps } from '@inertiajs/react';
import { FileDown, MapPin, Printer } from 'lucide-react';
import ReportBody from '@/components/attendance/report-body';
import ReportFilters from '@/components/attendance/report-filters';
import ReportLegend from '@/components/attendance/report-legend';
import PageHeader from '@/components/humetria/page-header';
import { Button } from '@/components/ui/button';
import { attendanceTrail } from '@/lib/attendance/trail';
import { weekTitle } from '@/lib/attendance/week-text';
import type { AttendanceReportProps } from '@/types';

/**
 * The report for the authority (LFT art. 132-XXXIV; pantallas Empleados and Eval-Cerrada: header with the download, the
 * period's figures, the people page by page): every day of every person in one center and a period, to hand over.
 */
export default function AttendanceReport(props: AttendanceReportProps) {
    const { center, period, exportUrl, printUrl, longPeriod } = props;
    setLayoutProps({
        breadcrumbs: attendanceTrail('Reporte para la autoridad'),
    });

    return (
        <>
            <Head title="Reporte para la autoridad · Asistencia" />
            <div className="attendance-report-print flex w-full flex-col gap-8 px-4 py-6 [page:attendance-report] md:px-10 md:py-8 print:max-w-none print:p-0">
                <PageHeader
                    caption="Registro de jornada"
                    title="Reporte para la autoridad"
                    description={
                        center === null
                            ? 'Cada día de cada persona en un centro y un periodo, listo para entregar cuando la autoridad laboral lo pida.'
                            : weekTitle(period.from, period.to)
                    }
                    // The center the report is of: a fact, so it stays when the header shows Asistencia's tabs.
                    {...(center === null
                        ? {}
                        : { facts: [{ icon: MapPin, text: center.name }] })}
                >
                    {/* The header's own row of actions wraps them on a phone: no row of ours that would not. */}
                    {exportUrl !== null && (
                        <>
                            {printUrl !== null && (
                                <Button asChild variant="outline">
                                    <a
                                        href={printUrl}
                                        target="_blank"
                                        rel="noreferrer"
                                    >
                                        <Printer aria-hidden />
                                        Imprimir o guardar PDF
                                    </a>
                                </Button>
                            )}
                            <Button asChild>
                                <a href={exportUrl} download>
                                    <FileDown aria-hidden />
                                    Descargar CSV
                                </a>
                            </Button>
                        </>
                    )}
                </PageHeader>
                <ReportFilters
                    center={center}
                    period={period}
                    presets={props.presets}
                    limits={props.limits}
                />
                <ReportBody {...props} />
                <ReportLegend
                    generatedAt={props.generatedAt}
                    timezone={props.timezone}
                    onlyDownload={longPeriod !== null}
                />
            </div>
        </>
    );
}
