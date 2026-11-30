import ProgressBar from '@/components/humetria/progress-bar';
import KpiCard from '@/components/surveys/results/kpi-card';
import MainStatus from '@/components/surveys/results/main-status';
import { mainValueText } from '@/lib/surveys/results-text';
import type { SurveyMainIndicator } from '@/types';

/** The main question's figure against its goal and against what it was before. */
export default function MainCard({
    main,
    against,
    recommendFloor,
}: {
    main: SurveyMainIndicator | null;
    /** What the delta compares with: «la aplicación anterior». */
    against: string;
    recommendFloor: number;
}) {
    if (main === null) {
        return (
            <KpiCard
                label="Pregunta principal"
                value="—"
                note={`Aparece cuando la pregunta principal llega a su mínimo; un índice, desde ${recommendFloor} respuestas.`}
            />
        );
    }
    const value = mainValueText(main.type, main.value);
    const goal =
        main.goal === null ? null : mainValueText(main.type, main.goal);

    return (
        <KpiCard
            label={`${main.type === 'recommend' ? 'Índice de recomendación' : '% favorable'} · pregunta principal`}
            value={value}
            note={goal === null ? main.title : `Meta: ${goal}`}
            meter={
                main.goal !== null && main.goal > 0 ? (
                    <ProgressBar
                        value={Math.max(0, main.value)}
                        max={main.goal}
                        label={`${value} de una meta de ${goal ?? ''}`}
                    />
                ) : undefined
            }
        >
            <MainStatus main={main} against={against} />
        </KpiCard>
    );
}
