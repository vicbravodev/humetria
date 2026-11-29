import CardControls from '@/components/surveys/builder/card-controls';
import FieldErrors from '@/components/surveys/builder/field-errors';
import QuestionBody from '@/components/surveys/builder/question-body';
import QuestionTitle from '@/components/surveys/builder/question-title';
import { Badge } from '@/components/ui/badge';
import { Checkbox } from '@/components/ui/checkbox';
import { Label } from '@/components/ui/label';
import { questionTypeLabel } from '@/lib/surveys/question-types';
import type { QuestionBodyProps } from '@/types';

/**
 * One question of the builder: its number and type, the question (or the text a block reads), what its type asks for,
 * whether it is obligatory and the errors of the last save, by its key.
 */
export default function QuestionCard({
    number,
    edges,
    errors,
    onMove,
    onDuplicate,
    onRemove,
    ...body
}: QuestionBodyProps & {
    /** Its number among the questions; null for a block of text. */
    number: number | null;
    /** Whether it is the first question of all, or the last. */
    edges: { first: boolean; last: boolean };
    errors: string[] | undefined;
    onMove: (step: -1 | 1) => void;
    onDuplicate: () => void;
    onRemove: () => void;
}) {
    const { question, readOnly, change } = body;
    const id = question.key;
    const name =
        number === null ? 'el bloque de texto' : `la pregunta ${number}`;
    const invalid = errors !== undefined && errors.length > 0;

    return (
        <article
            aria-label={
                number === null ? 'Bloque de texto' : `Pregunta ${number}`
            }
            aria-invalid={invalid || undefined}
            className="flex flex-col gap-4 card p-5 aria-invalid:border-destructive"
        >
            <header className="flex flex-wrap items-center justify-between gap-2">
                <div className="flex items-center gap-2">
                    <span className="text-caption text-muted-foreground uppercase">
                        {number === null ? 'Texto' : `Pregunta ${number}`}
                    </span>
                    <Badge variant="outline">
                        {questionTypeLabel(question.type)}
                    </Badge>
                </div>
                {!readOnly && (
                    <CardControls
                        name={name}
                        edges={edges}
                        onMove={onMove}
                        onDuplicate={onDuplicate}
                        onRemove={onRemove}
                    />
                )}
            </header>
            <QuestionTitle
                question={question}
                readOnly={readOnly}
                describedBy={invalid ? `${id}-errors` : undefined}
                onChange={(title) =>
                    change((current) => ({ ...current, title }))
                }
            />
            <QuestionBody {...body} />
            {question.type !== 'info' && (
                <footer className="flex items-center gap-2 border-t pt-4">
                    <Checkbox
                        id={`${id}-required`}
                        checked={question.required}
                        disabled={readOnly}
                        onCheckedChange={(checked) =>
                            change((current) => ({
                                ...current,
                                required: checked === true,
                            }))
                        }
                    />
                    <Label htmlFor={`${id}-required`}>Obligatoria</Label>
                </footer>
            )}
            <FieldErrors id={`${id}-errors`} messages={errors} />
        </article>
    );
}
