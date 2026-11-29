import type { MatrixQuestion } from '@/lib/survey-definition';
import { cn } from '@/lib/utils';

const POINTS = [1, 2, 3, 4, 5];

/**
 * Several statements, each on the same five points: one row of five per statement, its two ends named once above. Native
 * radios per statement, so the arrows move within it.
 */
export default function MatrixAnswer({
    question,
    values,
    onChange,
    describedBy,
}: {
    question: MatrixQuestion;
    values: (number | null)[];
    onChange: (values: (number | null)[]) => void;
    describedBy: string | undefined;
}) {
    const [low, high] = question.scaleLabels;

    return (
        <div className="flex flex-col gap-4">
            <p className="text-sm text-muted-foreground">
                1 es «{low}» y 5 es «{high}».
            </p>
            {question.rows.map((row, index) => (
                <fieldset
                    key={row}
                    aria-describedby={describedBy}
                    className="flex flex-col gap-2"
                >
                    <legend className="mb-2 font-medium">{row}</legend>
                    <div className="grid grid-cols-5 gap-2">
                        {POINTS.map((point) => (
                            <label
                                key={point}
                                className={cn(
                                    'flex min-h-12 cursor-pointer items-center justify-center rounded-[10px] border border-input bg-card font-medium tabular-nums transition-colors duration-150 ease-out hover:bg-muted',
                                    'has-checked:border-2 has-checked:border-primary has-checked:bg-accent has-checked:font-semibold',
                                    'has-focus-visible:outline-2 has-focus-visible:outline-offset-2 has-focus-visible:outline-ring',
                                )}
                            >
                                <input
                                    type="radio"
                                    name={`${question.key}-${index}`}
                                    value={point}
                                    checked={values[index] === point}
                                    onChange={() =>
                                        onChange(
                                            question.rows.map((_, at) =>
                                                at === index
                                                    ? point
                                                    : (values[at] ?? null),
                                            ),
                                        )
                                    }
                                    className="sr-only"
                                />
                                {point}
                            </label>
                        ))}
                    </div>
                </fieldset>
            ))}
        </div>
    );
}
