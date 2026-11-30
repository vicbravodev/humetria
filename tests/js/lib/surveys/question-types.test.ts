import { describe, expect, it } from 'vite-plus/test';

import { questionTypeLabel, typeChoices } from '@/lib/surveys/question-types';

describe('the types of question', () => {
    it('names each type', () => {
        expect(questionTypeLabel('recommend')).toBe('Índice de recomendación');
        expect(questionTypeLabel('info')).toBe('Bloque de texto');
    });

    it('offers every type and says why one is not allowed', () => {
        const choices = typeChoices(['single_choice', 'yes_no', 'info']);

        expect(choices).toHaveLength(11);
        expect(choices.find((c) => c.type === 'yes_no')).toEqual({
            type: 'yes_no',
            label: 'Sí o no',
            hint: 'Dos respuestas',
            disabled: false,
        });
        expect(choices.find((c) => c.type === 'number')).toEqual({
            type: 'number',
            label: 'Número',
            hint: 'Solo en encuestas identificadas',
            disabled: true,
        });
    });
});
