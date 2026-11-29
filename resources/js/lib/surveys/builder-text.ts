import type { SurveyDefinition } from '@/lib/survey-definition';

/** How many questions and sections a definition holds; a block of text is not a question. */
export function sizeFact(definition: SurveyDefinition): string {
    const questions = definition.sections
        .flatMap((section) => section.questions)
        .filter((question) => question.type !== 'info').length;
    const sections = definition.sections.length;

    return `${questions} ${questions === 1 ? 'pregunta' : 'preguntas'} en ${sections} ${sections === 1 ? 'sección' : 'secciones'}`;
}

/** The state beside the title of the builder: only read, changes not saved yet, or nothing to say. */
export function builderStatus(editing: {
    editable: boolean;
    changed: boolean;
}): { label: string; variant: 'outline' | 'secondary' } | null {
    if (!editing.editable) {
        return { label: 'Solo lectura', variant: 'outline' };
    }

    return editing.changed
        ? { label: 'Cambios sin guardar', variant: 'secondary' }
        : null;
}

/** What a number input holds as a number, or null when it is empty. */
export function numberFrom(text: string): number | null {
    return text.trim() === '' ? null : Number(text);
}
