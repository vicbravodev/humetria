import ProgressBar from '@/components/humetria/progress-bar';
import KpiCard from '@/components/surveys/results/kpi-card';

/** How many answered, against how many were expected (by roster, the invited; by open link, the count RH wrote). */
export default function ParticipationCard({
    answered,
    expected,
}: {
    answered: number;
    expected: number | null;
}) {
    if (expected === null || expected === 0) {
        return (
            <KpiCard
                label="Participación"
                value={String(answered)}
                note={
                    answered === 1
                        ? 'respuesta recibida'
                        : 'respuestas recibidas'
                }
            />
        );
    }

    return (
        <KpiCard
            label="Participación"
            value={`${answered} de ${expected}`}
            note={`${Math.round((100 * answered) / expected)} % de las personas esperadas`}
            meter={
                <ProgressBar
                    value={answered}
                    max={expected}
                    label={`${answered} de ${expected} contestaron`}
                />
            }
        />
    );
}
