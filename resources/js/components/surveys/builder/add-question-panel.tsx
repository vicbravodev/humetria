import { Button } from '@/components/ui/button';
import type { QuestionType } from '@/lib/survey-definition';
import { addQuestion, addSection } from '@/lib/surveys/builder';
import { typeChoices } from '@/lib/surveys/question-types';
import type { BuilderScope } from '@/types';

/** «Agregar»: a question of each type, at the end of the last section, and a new section. */
export default function AddQuestionPanel({
    lastSection,
    allowedTypes,
    apply,
}: {
    lastSection: string | null;
    allowedTypes: QuestionType[];
    apply: BuilderScope['apply'];
}) {
    return (
        <section
            aria-labelledby="agregar"
            className="flex flex-col gap-4 rounded-xl border border-dashed p-6"
        >
            <div className="flex flex-col gap-1">
                {/* The title of a section not saved yet is in no prop: masked in recordings. */}
                <h2 id="agregar" className="ph-mask text-card-title">
                    {lastSection === null
                        ? 'Agregar la primera pregunta'
                        : `Agregar a «${lastSection}»`}
                </h2>
                <p className="text-sm text-muted-foreground">
                    La pregunta nueva va al final de la última sección. Luego la
                    subes o la bajas.
                </p>
            </div>
            <div className="grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
                {typeChoices(allowedTypes).map((choice) => (
                    <Button
                        key={choice.type}
                        variant="outline"
                        disabled={choice.disabled}
                        className="h-auto justify-start py-3 text-left whitespace-normal"
                        onClick={() =>
                            apply((d) => addQuestion(d, choice.type))
                        }
                    >
                        <span className="flex flex-col items-start gap-0.5">
                            <span className="font-medium">{choice.label}</span>
                            <span className="text-sm font-normal text-muted-foreground">
                                {choice.hint}
                            </span>
                        </span>
                    </Button>
                ))}
            </div>
            <div>
                <Button variant="outline" onClick={() => apply(addSection)}>
                    Agregar sección
                </Button>
            </div>
        </section>
    );
}
