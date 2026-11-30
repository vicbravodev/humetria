import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import type { NumberQuestion, PlainQuestion } from '@/lib/survey-definition';

const LIMITS = { short_text: 200, long_text: 2000 };

/** A text, short in a line or long in a box, with its counter; a number or a date in its own field. */
export default function TextAnswer({
    question,
    value,
    describedBy,
    onChange,
}: {
    question: PlainQuestion | NumberQuestion;
    value: string;
    /** The id of its error, while it has one. */
    describedBy: string | undefined;
    onChange: (value: string) => void;
}) {
    const common = {
        id: `answer-${question.key}`,
        'aria-label': question.title,
        'aria-invalid': describedBy !== undefined,
        'aria-describedby': describedBy,
        // An answer is never something to fill in from before, and on a tablet it would offer the person before's.
        autoComplete: 'off',
        value,
    };

    if (question.type === 'long_text') {
        return (
            <div className="flex flex-col gap-2">
                <Textarea
                    {...common}
                    maxLength={LIMITS.long_text}
                    rows={5}
                    onChange={(event) => onChange(event.target.value)}
                    className="min-h-36 text-lg"
                />
                <p className="text-right text-sm text-muted-foreground">
                    {value.length} de {LIMITS.long_text} caracteres
                </p>
            </div>
        );
    }

    return (
        <Input
            {...common}
            type={question.type === 'date' ? 'date' : 'text'}
            inputMode={question.type === 'number' ? 'decimal' : undefined}
            maxLength={LIMITS.short_text}
            onChange={(event) => onChange(event.target.value)}
            className="h-12 text-lg"
        />
    );
}
