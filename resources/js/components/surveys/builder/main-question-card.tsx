import FieldErrors from '@/components/surveys/builder/field-errors';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import type { SurveyDefinition } from '@/lib/survey-definition';
import {
    goalError,
    goalHint,
    goalRange,
    mainErrors,
    mainCandidates,
    setGoal,
    setMainQuestion,
} from '@/lib/surveys/builder-main';
import { numberFrom } from '@/lib/surveys/builder-text';
import { questionTypeLabel } from '@/lib/surveys/question-types';
import type { BuilderScope } from '@/types';

/** The value of the choice that leaves the main question to the first recommendation. */
const FIRST = 'first';

/**
 * «Indicador principal»: the question the results lead with and, optionally, its goal. With no choice it is the first
 * recommendation; a survey without a recommendation, scale or matrix has none.
 */
export default function MainQuestionCard({
    definition,
    scope,
}: {
    definition: SurveyDefinition;
    scope: BuilderScope;
}) {
    const { apply, errors, readOnly } = scope;
    const candidates = mainCandidates(definition);
    const range = goalRange(definition);
    const messages = mainErrors(definition, errors['main']);

    return (
        <section
            className="flex flex-col gap-4 card p-5 sm:p-6"
            aria-labelledby="indicador-principal"
        >
            <div className="flex flex-col gap-1">
                <h2 id="indicador-principal" className="text-card-title">
                    Indicador principal
                </h2>
                <p className="text-sm text-muted-foreground">
                    La pregunta con que abren los resultados, con su meta si la
                    tienes. Sin elegir, es la primera de recomendación.
                </p>
            </div>
            <div className="grid gap-3 sm:grid-cols-[minmax(0,1fr)_160px]">
                <div className="flex min-w-0 flex-col gap-2">
                    <Label htmlFor="main-question">Pregunta principal</Label>
                    <Select
                        value={definition.mainQuestionKey ?? FIRST}
                        disabled={readOnly || candidates.length === 0}
                        onValueChange={(key) =>
                            apply((d) =>
                                setMainQuestion(d, key === FIRST ? null : key),
                            )
                        }
                    >
                        <SelectTrigger id="main-question" className="w-full">
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value={FIRST}>
                                La primera de recomendación
                            </SelectItem>
                            {candidates.map((candidate) => (
                                <SelectItem
                                    key={candidate.key}
                                    value={candidate.key}
                                >
                                    {`Pregunta ${candidate.number ?? ''} · ${questionTypeLabel(candidate.type)}${candidate.title === '' ? '' : ` · ${candidate.title}`}`}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                </div>
                <div className="flex flex-col gap-2">
                    <Label htmlFor="main-goal" optional>
                        Meta
                    </Label>
                    <Input
                        id="main-goal"
                        type="number"
                        step={1}
                        min={range?.min}
                        max={range?.max}
                        value={definition.goal ?? ''}
                        aria-invalid={goalError(definition) !== null}
                        aria-describedby={
                            messages.length > 0 ? 'main-errors' : undefined
                        }
                        disabled={readOnly || range === null}
                        onChange={(event) =>
                            apply((d) =>
                                setGoal(d, numberFrom(event.target.value)),
                            )
                        }
                    />
                </div>
            </div>
            <p className="text-sm text-muted-foreground">
                {goalHint(definition)}
            </p>
            <FieldErrors id="main-errors" messages={messages} />
        </section>
    );
}
