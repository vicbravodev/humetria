import OptionRows from '@/components/humetria/option-rows';
import type { Answer } from '@/lib/survey-answers';

/**
 * A scale of five points as full-width rows, its two ends named; a yes or no the same way, side by side when there is room.
 * The tones are the accent's, never the colors of risk. Choosing only marks it.
 */
export default function ScaleAnswer({
    name,
    legend,
    options,
    answer,
    onAnswer,
    describedBy,
}: {
    name: string;
    legend: string;
    options: { value: string; label: string }[];
    answer: Answer | undefined;
    onAnswer: (value: Answer) => void;
    describedBy: string | undefined;
}) {
    const numeric = options.every((option) => /^\d$/.test(option.value));

    return (
        <OptionRows
            name={name}
            legend={legend}
            shown={false}
            multiple={false}
            columns={numeric ? 1 : 2}
            options={options}
            describedBy={describedBy}
            value={answer === undefined ? null : String(answer)}
            onChange={(value) => {
                if (typeof value === 'string') {
                    onAnswer(numeric ? Number(value) : value);
                }
            }}
        />
    );
}
