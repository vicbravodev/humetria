import OptionBars from '@/components/surveys/results/option-bars';
import { signed } from '@/lib/surveys/results-text';
import { cn } from '@/lib/utils';
import type { SurveyQuestionResult } from '@/types';

/** A recommendation: those who would not, the indifferent and those who would, and the index; under its floor, only the 0–10. */
export default function RecommendSplit({
    result,
    floor,
}: {
    result: SurveyQuestionResult;
    floor: number;
}) {
    const split = result.recommend;
    if (split === null) {
        return (
            <div className="flex flex-col gap-3">
                <OptionBars options={result.options ?? []} multiple={false} />
                <p className="text-sm text-muted-foreground">
                    El índice se calcula desde {floor} respuestas; debajo, solo
                    la distribución.
                </p>
            </div>
        );
    }
    const parts = [
        {
            pct: split.detractors,
            tone: 'bg-muted-foreground',
            text: 'no lo recomendarían (0 a 6)',
        },
        {
            pct: split.passives,
            tone: 'bg-chart-4',
            text: 'indiferentes (7 y 8)',
        },
        {
            pct: split.promoters,
            tone: 'bg-primary',
            text: 'lo recomendarían (9 y 10)',
        },
    ];

    return (
        <div className="@container flex flex-col gap-3">
            <div
                role="img"
                aria-label={parts
                    .map((part) => `${part.pct} % ${part.text}`)
                    .join(', ')}
                className="flex h-3.5 w-full gap-0.5 overflow-hidden rounded-full"
            >
                {parts.map((part) => (
                    <span
                        key={part.text}
                        className={cn('block h-full', part.tone)}
                        style={{ width: `${part.pct}%` }}
                    />
                ))}
            </div>
            <ul className="grid gap-x-4 gap-y-1 text-sm @sm:grid-cols-3">
                {parts.map((part) => (
                    <li key={part.text} className="flex items-start gap-2">
                        <span
                            aria-hidden
                            className={cn(
                                'mt-1.5 inline-block size-2.5 shrink-0 rounded-mark',
                                part.tone,
                            )}
                        />
                        <span>
                            <strong className="font-semibold tabular-nums">
                                {part.pct} %
                            </strong>{' '}
                            {part.text}
                        </span>
                    </li>
                ))}
            </ul>
            <p className="text-sm text-muted-foreground">
                {split.promoters} % menos {split.detractors} %:{' '}
                {signed(split.score)}. Se calcula desde {floor} respuestas;
                debajo, solo la distribución.
            </p>
        </div>
    );
}
