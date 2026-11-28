import { useState } from 'react';
import VacancyKnockoutFields from '@/components/recruitment/vacancy-knockout-fields';
import VacancyQuestionType from '@/components/recruitment/vacancy-question-type';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import {
    canKnockout,
    draftOf,
    questionOf,
    ready,
} from '@/lib/recruitment/question-draft';
import type { QuestionDraft } from '@/lib/recruitment/question-draft';
import { answersOf } from '@/lib/recruitment/vacancies';
import type { VacancyQuestion } from '@/types';

/**
 * A question to whoever applies, new or being changed: its text, its kind and, for a yes-or-no or a choice, whether it is
 * a knockout and which answers pass. It stays with the form; nothing is sent until the vacancy is saved.
 */
export default function VacancyQuestionDialog({
    question,
    isNew,
    onClose,
    onSave,
}: {
    question: VacancyQuestion;
    isNew: boolean;
    onClose: () => void;
    onSave: (question: VacancyQuestion) => void;
}) {
    const [draft, setDraft] = useState(() => draftOf(question));
    const change = (patch: Partial<QuestionDraft>) =>
        setDraft({ ...draft, ...patch });
    const kept = questionOf(draft);

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>
                        {isNew ? 'Nueva pregunta' : 'Editar pregunta'}
                    </DialogTitle>
                    <DialogDescription>
                        Una respuesta eliminatoria no rechaza sola: marca la
                        postulación y tú decides.
                    </DialogDescription>
                </DialogHeader>
                <div className="grid gap-5">
                    <div className="grid gap-2">
                        <Label htmlFor="question-text">Pregunta</Label>
                        <Input
                            id="question-text"
                            maxLength={300}
                            value={draft.text}
                            onChange={(event) =>
                                change({ text: event.target.value })
                            }
                        />
                    </div>
                    <VacancyQuestionType
                        value={draft.type}
                        onChange={(type) => change({ type })}
                    />
                    {draft.type === 'choice' && (
                        <div className="grid gap-2">
                            <Label htmlFor="question-options">
                                Opciones, una por renglón
                            </Label>
                            <Textarea
                                id="question-options"
                                rows={4}
                                value={draft.optionsText}
                                onChange={(event) =>
                                    change({ optionsText: event.target.value })
                                }
                            />
                        </div>
                    )}
                    {canKnockout(draft.type) && (
                        <VacancyKnockoutFields
                            draft={draft}
                            answers={answersOf(kept)}
                            onChange={change}
                        />
                    )}
                </div>
                <DialogFooter>
                    <Button type="button" variant="outline" onClick={onClose}>
                        Cancelar
                    </Button>
                    <Button
                        type="button"
                        disabled={!ready(kept)}
                        onClick={() => onSave(kept)}
                    >
                        Guardar pregunta
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
