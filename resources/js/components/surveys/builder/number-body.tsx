import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import type { NumberQuestion } from '@/lib/survey-definition';
import { numberFrom } from '@/lib/surveys/builder-text';
import type { QuestionBodyProps } from '@/types';

const ENDS = [
    { end: 'min', label: 'Desde' },
    { end: 'max', label: 'Hasta' },
] as const;

/** A question answered with a number, only in an identified survey; «Desde» and «Hasta» bound it, both optional. */
export default function NumberBody({
    question,
    readOnly,
    change,
}: QuestionBodyProps) {
    if (question.type !== 'number') {
        return null;
    }
    const set = (end: 'min' | 'max', text: string) =>
        change((current) =>
            current.type === 'number'
                ? ({
                      ...current,
                      [end]: numberFrom(text),
                  } satisfies NumberQuestion)
                : current,
        );

    return (
        <>
            <div className="grid gap-3 sm:grid-cols-2">
                {ENDS.map(({ end, label }) => (
                    <div key={end} className="flex flex-col gap-2">
                        <Label htmlFor={`${question.key}-${end}`}>
                            {label}
                        </Label>
                        <Input
                            id={`${question.key}-${end}`}
                            type="number"
                            step="any"
                            value={question[end] ?? ''}
                            disabled={readOnly}
                            onChange={(event) => set(end, event.target.value)}
                        />
                    </div>
                ))}
            </div>
            <p className="text-sm text-muted-foreground">
                Deja vacío «Desde» o «Hasta» si no tiene límite. Solo en
                encuestas identificadas.
            </p>
        </>
    );
}
