import Notice from '@/components/humetria/notice';
import FieldErrors from '@/components/surveys/builder/field-errors';
import QuestionCard from '@/components/surveys/builder/question-card';
import RuleEditor from '@/components/surveys/builder/rule-editor';
import SectionHeading from '@/components/surveys/builder/section-heading';
import type { Section } from '@/lib/survey-definition';
import {
    duplicateQuestion,
    moveQuestion,
    removeQuestion,
    renameOption,
    ruleCandidates,
    setRule,
    updateQuestion,
} from '@/lib/surveys/builder';
import type { BuilderScope } from '@/types';

/**
 * One section of the builder: its title, the rule that shows it and its questions, numbered among all of them. A section with no questions can be taken away.
 */
export default function SectionCard({
    section,
    position,
    numbers,
    scope,
    candidates,
}: {
    section: Section;
    position: { index: number; total: number };
    /** The number of each question among all of them (null for a block of text). */
    numbers: Record<string, number | null>;
    scope: BuilderScope;
    candidates: ReturnType<typeof ruleCandidates>;
}) {
    const { apply, errors, readOnly } = scope;
    const ordinal = position.index + 1;

    return (
        <section
            aria-label={`Sección ${ordinal}: ${section.title}`}
            className="flex flex-col gap-4 rounded-xl border bg-muted p-4 sm:p-6"
        >
            <SectionHeading
                section={section}
                position={position}
                scope={scope}
            />
            {scope.dropped[section.key] !== undefined && (
                <Notice>{scope.dropped[section.key]}</Notice>
            )}
            <RuleEditor
                rule={section.visibleWhen}
                candidates={candidates}
                readOnly={readOnly}
                onChange={(rule) => apply((d) => setRule(d, section.key, rule))}
            />
            <FieldErrors
                id={`${section.key}-errors`}
                messages={errors[section.key]}
            />
            {section.questions.length === 0 && (
                <p className="text-sm text-muted-foreground">
                    Esta sección aún no tiene preguntas.
                </p>
            )}
            {section.questions.map((question, at) => (
                <QuestionCard
                    key={question.key}
                    question={question}
                    number={numbers[question.key] ?? null}
                    edges={{
                        first: position.index === 0 && at === 0,
                        last:
                            position.index === position.total - 1 &&
                            at === section.questions.length - 1,
                    }}
                    errors={errors[question.key]}
                    readOnly={readOnly}
                    identified={scope.identified}
                    change={(change) =>
                        apply((d) => updateQuestion(d, question.key, change))
                    }
                    renameOption={(index, text) =>
                        apply((d) =>
                            renameOption(
                                d,
                                { questionKey: question.key, index },
                                text,
                            ),
                        )
                    }
                    onMove={(step) =>
                        apply((d) => moveQuestion(d, question.key, step))
                    }
                    onDuplicate={() =>
                        apply((d) => duplicateQuestion(d, question.key))
                    }
                    onRemove={() =>
                        apply((d) => removeQuestion(d, question.key))
                    }
                />
            ))}
        </section>
    );
}
