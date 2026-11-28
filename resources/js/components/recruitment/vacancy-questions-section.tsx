import { Plus } from 'lucide-react';
import { useState } from 'react';
import VacancyQuestionDialog from '@/components/recruitment/vacancy-question-dialog';
import VacancyQuestionRow from '@/components/recruitment/vacancy-question-row';
import VacancySection from '@/components/recruitment/vacancy-section';
import { Button } from '@/components/ui/button';
import { draftOf } from '@/lib/recruitment/question-draft';
import type { VacancyQuestion } from '@/types';

type Errors = Partial<Record<string, string>>;
type Listed = VacancyQuestion & { key: number };

/** The first error of a question of the list: its text, its knockout or its answers. */
const errorOf = (errors: Errors, index: number) =>
    errors[`questions.${index}.text`] ??
    errors[`questions.${index}.knockout_answer`] ??
    errors[`questions.${index}.knockout`];

/** «Preguntas al postularse»: the questions of the vacancy, in order, each with its kind and whether it is a knockout. */
export default function VacancyQuestionsSection({
    initial,
    errors,
}: {
    initial: VacancyQuestion[];
    errors: Errors;
}) {
    const [questions, setQuestions] = useState<Listed[]>(() =>
        initial.map((question, key) => ({ ...question, key })),
    );
    const [editing, setEditing] = useState<{
        key: number | null;
        question: VacancyQuestion;
    } | null>(null);
    const save = (question: VacancyQuestion) => {
        const key =
            editing?.key ??
            Math.max(-1, ...questions.map((other) => other.key)) + 1;
        setQuestions(
            editing?.key === null
                ? [...questions, { ...question, key }]
                : questions.map((other) =>
                      other.key === key ? { ...question, key } : other,
                  ),
        );
        setEditing(null);
    };

    return (
        <VacancySection
            id="vacancy-questions"
            title="Preguntas al postularse"
            description="Una respuesta eliminatoria no rechaza sola: marca la postulación «No cumple requisito indispensable» y tú decides."
        >
            {questions.length > 0 && (
                <ul
                    aria-label="Preguntas al postularse"
                    className="rounded-[10px] border"
                >
                    {questions.map((question, index) => (
                        <VacancyQuestionRow
                            key={question.key}
                            question={question}
                            index={index}
                            row={{
                                error: errorOf(errors, index),
                                onEdit: () =>
                                    setEditing({ key: question.key, question }),
                                onRemove: () =>
                                    setQuestions(
                                        questions.filter(
                                            (other) =>
                                                other.key !== question.key,
                                        ),
                                    ),
                            }}
                        />
                    ))}
                </ul>
            )}
            <Button
                type="button"
                variant="outline"
                className="self-start"
                onClick={() =>
                    setEditing({ key: null, question: draftOf(null) })
                }
            >
                <Plus aria-hidden />
                Agregar pregunta
            </Button>
            {editing !== null && (
                <VacancyQuestionDialog
                    question={editing.question}
                    isNew={editing.key === null}
                    onClose={() => setEditing(null)}
                    onSave={save}
                />
            )}
        </VacancySection>
    );
}
