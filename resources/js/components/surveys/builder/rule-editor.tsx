import RuleSelects from '@/components/surveys/builder/rule-selects';
import { Button } from '@/components/ui/button';
import type { Question, VisibilityRule } from '@/lib/survey-definition';
import { ruleAnswers } from '@/lib/surveys/builder';

/**
 * «Mostrar esta sección solo si…»: a question of one answer or of yes and no of an earlier section, and the answer that
 * shows it. Whoever does not give it skips the section.
 */
export default function RuleEditor({
    rule,
    candidates,
    readOnly,
    onChange,
}: {
    rule: VisibilityRule | null;
    candidates: Question[];
    readOnly: boolean;
    onChange: (rule: VisibilityRule | null) => void;
}) {
    const first = candidates[0];
    const answer = first === undefined ? undefined : ruleAnswers(first)?.[0];
    if (rule === null) {
        return readOnly ||
            first === undefined ||
            answer === undefined ? null : (
            <div>
                <Button
                    variant="ghost"
                    size="sm"
                    onClick={() =>
                        onChange({
                            questionKey: first.key,
                            equals: answer.value,
                        })
                    }
                >
                    Agregar regla: mostrar esta sección solo si…
                </Button>
            </div>
        );
    }

    return (
        <div className="flex flex-col gap-3 rounded-lg bg-accent p-4">
            <p className="font-medium">Mostrar esta sección solo si</p>
            <div className="flex flex-wrap items-center gap-2">
                <RuleSelects
                    rule={rule}
                    candidates={candidates}
                    readOnly={readOnly}
                    onChange={onChange}
                />
                {!readOnly && (
                    <Button
                        variant="ghost"
                        size="sm"
                        onClick={() => onChange(null)}
                    >
                        Quitar regla
                    </Button>
                )}
            </div>
            <p className="text-sm text-muted-foreground">
                Solo se elige una pregunta de opción única o de sí o no de una
                sección anterior. Quien no cumpla la regla salta esta sección.
            </p>
        </div>
    );
}
