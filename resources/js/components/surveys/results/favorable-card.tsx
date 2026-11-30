import ProgressBar from '@/components/humetria/progress-bar';
import KpiCard from '@/components/surveys/results/kpi-card';
import { signed } from '@/lib/surveys/results-text';

/** The average favorable share of the scales and matrix rows shown, and how much it moved. */
export default function FavorableCard({
    favorable,
    against,
}: {
    favorable: { value: number; delta: number | null } | null;
    against: string | null;
}) {
    if (favorable === null) {
        return (
            <KpiCard
                label="Favorable general"
                value="—"
                note="Aparece cuando una escala o una matriz llega a su mínimo."
            />
        );
    }

    return (
        <KpiCard
            label="Favorable general"
            value={`${favorable.value} %`}
            note="Promedio de las escalas y la matriz (4 y 5)"
            meter={
                <ProgressBar
                    value={favorable.value}
                    max={100}
                    label={`${favorable.value} % favorable`}
                />
            }
        >
            {favorable.delta !== null && against !== null && (
                <p className="text-sm text-muted-foreground tabular-nums">
                    {signed(favorable.delta)} puntos contra {against}
                </p>
            )}
        </KpiCard>
    );
}
