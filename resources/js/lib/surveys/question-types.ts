import { QUESTION_TYPES } from '@/lib/survey-definition';
import type { QuestionType } from '@/lib/survey-definition';

/** How the builder names each type of question, and the hint under it in «Agregar». */
const TYPES: Record<QuestionType, { label: string; hint: string }> = {
    single_choice: {
        label: 'Opción única',
        hint: 'Una sola respuesta de una lista',
    },
    multiple_choice: {
        label: 'Opción múltiple',
        hint: 'Varias respuestas de una lista',
    },
    scale: { label: 'Escala 1 a 5', hint: 'Con etiquetas en los extremos' },
    matrix: { label: 'Matriz', hint: 'Varias afirmaciones, la misma escala' },
    recommend: { label: 'Índice de recomendación', hint: 'De 0 a 10' },
    short_text: { label: 'Texto corto', hint: 'Una línea' },
    long_text: { label: 'Texto largo', hint: 'Un párrafo' },
    yes_no: { label: 'Sí o no', hint: 'Dos respuestas' },
    number: { label: 'Número', hint: 'Un número entero' },
    date: { label: 'Fecha', hint: 'Un día del calendario' },
    info: { label: 'Bloque de texto', hint: 'Información, no se contesta' },
};

export function questionTypeLabel(type: QuestionType): string {
    return TYPES[type].label;
}

/** Every type, in order, with whether this survey may use it; one it may not says why. */
export function typeChoices(
    allowed: readonly QuestionType[],
): { type: QuestionType; label: string; hint: string; disabled: boolean }[] {
    return QUESTION_TYPES.map((type) => {
        const disabled = !allowed.includes(type);

        return {
            type,
            label: TYPES[type].label,
            hint: disabled
                ? 'Solo en encuestas identificadas'
                : TYPES[type].hint,
            disabled,
        };
    });
}
