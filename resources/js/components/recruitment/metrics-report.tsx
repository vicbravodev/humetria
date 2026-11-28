import ColumnChart from '@/components/humetria/column-chart';
import MetricsBars from '@/components/recruitment/metrics-bars';
import MetricsKpi from '@/components/recruitment/metrics-kpi';
import type { RecruitmentMetricsProps } from '@/types';

/** What Métricas shows when the period has something: the three KPI, the two bar charts and the months. */
export default function MetricsReport({
    kpis,
    funnel,
    sources,
    months,
}: RecruitmentMetricsProps) {
    return (
        <>
            <div className="grid grid-cols-[repeat(auto-fit,minmax(16rem,1fr))] gap-4">
                {kpis.map((kpi) => (
                    <MetricsKpi key={kpi.label} kpi={kpi} />
                ))}
            </div>
            <div className="flex flex-wrap items-start gap-6">
                <MetricsBars
                    id="metrics-funnel"
                    title="Conversión por etapa"
                    description="De las postulaciones del periodo, cuántas llegaron a cada etapa o la pasaron, y qué parte de la anterior pasó."
                    bars={funnel}
                    className="flex-[999_1_35rem]"
                />
                <MetricsBars
                    id="metrics-sources"
                    title="De dónde llegó quien se contrató"
                    description="La fuente se elige al postularse y no se puede dejar vacía."
                    bars={sources}
                    className="flex-[1_1_20rem]"
                />
            </div>
            <section
                aria-labelledby="metrics-months"
                className="flex flex-col gap-4 card p-6"
            >
                <div className="flex flex-col gap-1">
                    <h2 id="metrics-months" className="text-xl font-semibold">
                        Tiempo para cubrir, por mes
                    </h2>
                    <p className="text-sm text-muted-foreground">
                        Mediana en días de las ofertas aceptadas cada mes.
                    </p>
                </div>
                {months.length === 0 ? (
                    <p className="text-sm text-muted-foreground">
                        Ninguna oferta aceptada en el periodo.
                    </p>
                ) : (
                    <ColumnChart
                        label="Tiempo para cubrir por mes"
                        columns={months}
                    />
                )}
            </section>
        </>
    );
}
