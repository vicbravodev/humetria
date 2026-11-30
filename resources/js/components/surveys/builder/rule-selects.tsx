import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import type { Question, VisibilityRule } from '@/lib/survey-definition';
import { ruleAnswers } from '@/lib/surveys/builder';

/** The question a rule uses and the answer it waits for; choosing another question waits for its first answer. */
export default function RuleSelects({
    rule,
    candidates,
    readOnly,
    onChange,
}: {
    rule: VisibilityRule;
    candidates: Question[];
    readOnly: boolean;
    onChange: (rule: VisibilityRule | null) => void;
}) {
    const question = candidates.find((q) => q.key === rule.questionKey);
    // An option still being written has no text to wait for yet.
    const answers = (
        question === undefined ? [] : (ruleAnswers(question) ?? [])
    ).filter((answer) => answer.value !== '');

    return (
        <>
            <Select
                value={rule.questionKey}
                disabled={readOnly}
                onValueChange={(key) => {
                    const chosen = candidates.find((q) => q.key === key);
                    const first =
                        chosen === undefined
                            ? undefined
                            : ruleAnswers(chosen)?.[0];
                    onChange(
                        first === undefined
                            ? null
                            : { questionKey: key, equals: first.value },
                    );
                }}
            >
                <SelectTrigger
                    aria-label="Pregunta de la regla"
                    className="w-full max-w-[340px]"
                >
                    <SelectValue />
                </SelectTrigger>
                <SelectContent>
                    {candidates.map((candidate) => (
                        <SelectItem key={candidate.key} value={candidate.key}>
                            {candidate.title === ''
                                ? 'Pregunta sin texto'
                                : candidate.title}
                        </SelectItem>
                    ))}
                </SelectContent>
            </Select>
            <span className="text-muted-foreground">respondió</span>
            <Select
                value={rule.equals}
                disabled={readOnly}
                onValueChange={(equals) => onChange({ ...rule, equals })}
            >
                <SelectTrigger
                    aria-label="Respuesta de la regla"
                    className="w-40"
                >
                    <SelectValue />
                </SelectTrigger>
                <SelectContent>
                    {answers.map((answer) => (
                        <SelectItem key={answer.value} value={answer.value}>
                            {answer.label}
                        </SelectItem>
                    ))}
                </SelectContent>
            </Select>
        </>
    );
}
