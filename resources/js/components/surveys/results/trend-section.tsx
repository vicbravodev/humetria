import TrendChart from '@/components/surveys/results/trend-chart';
import { mainValueText } from '@/lib/surveys/results-text';
import type { SurveyResultsPage } from '@/types';

/** The main indicator of a sum, application by application: the chart and, under it, each application by name. */
export default function TrendSection({
    trend,
    value,
}: {
    trend: NonNullable<SurveyResultsPage['trend']>;
    /** The value summed: «Laura Pérez». */
    value: string;
}) {
    const title =
        trend.type === 'recommend'
            ? 'Índice de recomendación'
            : '% favorable de la pregunta principal';

    return (
        <section
            className="flex flex-col gap-4 card p-5 sm:p-6"
            aria-labelledby="tendencia"
        >
            <div className="flex flex-col gap-1">
                <h2 id="tendencia" className="text-xl font-semibold">
                    {title}, aplicación por aplicación
                </h2>
                <p className="text-sm text-muted-foreground">
                    {value}.{' '}
                    {trend.goal === null
                        ? 'La pregunta principal no tiene meta.'
                        : `La línea punteada es la meta de ${mainValueText(trend.type, trend.goal)}.`}
                </p>
            </div>
            {trend.points.length === 0 ? (
                <p className="text-sm text-muted-foreground">
                    Ninguna aplicación de la suma tiene la pregunta principal.
                </p>
            ) : (
                <TrendChart trend={trend} />
            )}
            <ol className="flex flex-col gap-1 text-sm">
                {trend.points.map((point, index) => (
                    <li
                        key={`${point.name}-${index}`}
                        className="flex items-baseline justify-between gap-4"
                    >
                        <span className="min-w-0">
                            {point.name}{' '}
                            <span className="text-muted-foreground">
                                · {point.closesOn}
                            </span>
                        </span>
                        <span className="font-medium tabular-nums">
                            {point.value === null
                                ? 'Protegido'
                                : mainValueText(trend.type, point.value)}
                        </span>
                    </li>
                ))}
            </ol>
        </section>
    );
}
