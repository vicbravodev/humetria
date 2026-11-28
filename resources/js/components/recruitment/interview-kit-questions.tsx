import { Plus } from 'lucide-react';
import { useState } from 'react';
import AiKitProposals from '@/components/recruitment/ai-kit-proposals';
import InterviewKitQuestion from '@/components/recruitment/interview-kit-question';
import { Button } from '@/components/ui/button';
import type { Option } from '@/lib/option-search';
import type { KitQuestion } from '@/types';

type Listed = KitQuestion & { key: number };

/**
 * The questions of a kit as the sheet edits them: in order, removable, a new one with the anchors it starts with; those the
 * AI proposes are added at the end, to keep, change or remove before saving.
 */
export default function InterviewKitQuestions({
    initial,
    criteria,
    defaultAnchors,
    aiVacancyId,
    errors,
}: {
    initial: KitQuestion[];
    criteria: Option[];
    defaultAnchors: string[];
    aiVacancyId: string | null;
    errors: Partial<Record<string, string>>;
}) {
    const [questions, setQuestions] = useState<Listed[]>(() =>
        initial.map((question, key) => ({ ...question, key })),
    );
    const append = (added: KitQuestion[]) =>
        setQuestions((current) => {
            const next = Math.max(-1, ...current.map((other) => other.key)) + 1;

            return [
                ...current,
                ...added.map((question, index) => ({
                    ...question,
                    key: next + index,
                })),
            ];
        });
    const add = () =>
        append([
            { id: null, criterionId: '', text: '', anchors: defaultAnchors },
        ]);

    return (
        <>
            {questions.length === 0 && (
                <p className="text-muted-foreground">
                    Este kit aún no tiene preguntas.
                </p>
            )}
            {questions.map((question, index) => (
                <InterviewKitQuestion
                    key={question.key}
                    index={index}
                    question={question}
                    criteria={criteria}
                    errors={errors}
                    onRemove={() =>
                        setQuestions(
                            questions.filter(
                                (other) => other.key !== question.key,
                            ),
                        )
                    }
                />
            ))}
            <Button
                type="button"
                variant="outline"
                className="justify-self-start"
                onClick={add}
            >
                <Plus aria-hidden />
                Agregar pregunta al kit
            </Button>
            {aiVacancyId !== null && (
                <AiKitProposals vacancyId={aiVacancyId} onProposed={append} />
            )}
        </>
    );
}
