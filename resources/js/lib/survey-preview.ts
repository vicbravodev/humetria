import type { Question } from '@/lib/survey-definition';

/** A text still blank in the builder, named by its place so every field of the preview has a name of its own. */
function named(texts: string[], noun: string): string[] {
    return texts.map((each, index) =>
        each.trim() === '' ? `${noun} ${index + 1}` : each,
    );
}

/**
 * A question of the builder as the preview hands it to the fields the person answers with: its names start with
 * `preview-`, apart from the editor's, and what is still blank in the draft gets a name.
 */
export function previewQuestion(question: Question): Question {
    const key = `preview-${question.key}`;
    const title =
        question.type !== 'info' && question.title.trim() === ''
            ? 'Pregunta sin texto'
            : question.title;

    switch (question.type) {
        case 'matrix':
            return {
                ...question,
                key,
                title,
                rows: named(question.rows, 'Fila'),
            };
        case 'single_choice':
        case 'multiple_choice':
            return {
                ...question,
                key,
                title,
                options: named(question.options, 'Opción'),
            };
        default:
            return { ...question, key, title };
    }
}
