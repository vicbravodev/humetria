import { describe, expect, it } from 'vite-plus/test';

import type { Question } from '@/lib/survey-definition';
import { previewQuestion } from '@/lib/survey-preview';

/*
 * A question of the builder as the preview hands it to the fields the person answers with: its names apart from the
 * editor's, and a draft not saved yet (blank texts) still drawn with a name for every field.
 */
describe('previewQuestion', () => {
    it('sets its names apart from the editor and keeps the rest', () => {
        const question: Question = {
            key: 'q_content1',
            type: 'scale',
            title: 'El contenido fue útil',
            required: true,
            scaleLabels: ['Nada', 'Mucho'],
        };

        expect(previewQuestion(question)).toEqual({
            ...question,
            key: 'preview-q_content1',
        });
    });

    it('names a question without text, but not a block of text', () => {
        expect(
            previewQuestion({
                key: 'q_short001',
                type: 'short_text',
                title: '  ',
                required: false,
            }).title,
        ).toBe('Pregunta sin texto');
        expect(
            previewQuestion({
                key: 'q_info0001',
                type: 'info',
                title: '',
                required: false,
            }).title,
        ).toBe('');
    });

    it('numbers the rows and options still blank, each its own', () => {
        expect(
            previewQuestion({
                key: 'q_teacher1',
                type: 'matrix',
                title: 'Sobre el instructor',
                required: true,
                rows: ['Dominaba el tema', '', ' '],
                scaleLabels: ['Nada', 'Mucho'],
            }),
        ).toMatchObject({ rows: ['Dominaba el tema', 'Fila 2', 'Fila 3'] });
        expect(
            previewQuestion({
                key: 'q_length01',
                type: 'single_choice',
                title: '¿Cómo fue?',
                required: true,
                options: ['', 'Adecuada'],
                allowOther: false,
            }),
        ).toMatchObject({ options: ['Opción 1', 'Adecuada'] });
    });
});
