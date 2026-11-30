import FavorableCard from '@/components/surveys/results/favorable-card';
import KpiCard from '@/components/surveys/results/kpi-card';
import MainCard from '@/components/surveys/results/main-card';
import ParticipationCard from '@/components/surveys/results/participation-card';
import type { SurveyResultsSummary } from '@/types';

/** The four figures results lead with: participation, the main question, the favorable share and the comments. */
export default function ResultsSummary({
    summary,
    against,
    recommendFloor,
}: {
    summary: SurveyResultsSummary;
    /** What the deltas compare with; null when there is nothing before. */
    against: string | null;
    recommendFloor: number;
}) {
    const { comments } = summary;

    return (
        <section
            aria-label="Resumen"
            className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4"
        >
            <ParticipationCard {...summary.participation} />
            <MainCard
                main={summary.main}
                against={against ?? ''}
                recommendFloor={recommendFloor}
            />
            <FavorableCard favorable={summary.favorable} against={against} />
            <KpiCard
                label="Comentarios"
                value={String(comments.count)}
                note={
                    comments.count > 0
                        ? 'Ya puedes leerlos en el detalle de cada pregunta.'
                        : `Se leen desde ${comments.floor} por pregunta.`
                }
            >
                {comments.count > 0 && (
                    <a
                        href="#textos"
                        className="inline-flex min-h-11 items-center self-start text-sm font-medium"
                    >
                        Leer comentarios
                    </a>
                )}
            </KpiCard>
        </section>
    );
}
