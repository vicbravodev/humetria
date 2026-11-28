import type { VacancyQuestion, VacancyQuestionType } from '@/types';

/** A question as the dialog writes it: its options as typed, one per line. */
export type QuestionDraft = VacancyQuestion & { optionsText: string };

export function draftOf(question: VacancyQuestion | null): QuestionDraft {
    const base: VacancyQuestion = question ?? {
        id: null,
        text: '',
        type: 'yes_no',
        options: [],
        knockout: false,
        knockoutAnswer: [],
    };

    return { ...base, optionsText: base.options.join('\n') };
}

/** Whether a question of that type can be a knockout: only one with closed answers. */
export function canKnockout(type: VacancyQuestionType): boolean {
    return type === 'yes_no' || type === 'choice';
}

/** The question the dialog keeps: options from the lines, knockout only where it can be, answers that still exist. */
export function questionOf(draft: QuestionDraft): VacancyQuestion {
    const options =
        draft.type === 'choice'
            ? draft.optionsText
                  .split('\n')
                  .map((line) => line.trim())
                  .filter((line) => line !== '')
            : [];
    const answers = draft.type === 'yes_no' ? ['yes', 'no'] : options;
    const knockout = draft.knockout && canKnockout(draft.type);

    return {
        id: draft.id,
        text: draft.text.trim(),
        type: draft.type,
        options,
        knockout,
        knockoutAnswer: knockout
            ? draft.knockoutAnswer.filter((answer) => answers.includes(answer))
            : [],
    };
}

/** A question the dialog can keep: it has its text, a choice has two options and a knockout has an answer that passes. */
export function ready(question: VacancyQuestion): boolean {
    return (
        question.text !== '' &&
        (question.type !== 'choice' || question.options.length >= 2) &&
        (!question.knockout || question.knockoutAnswer.length > 0)
    );
}
