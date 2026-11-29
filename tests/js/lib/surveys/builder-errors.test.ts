import { describe, expect, it } from 'vite-plus/test';

import type { SurveyDefinition } from '@/lib/survey-definition';
import { errorsByKey } from '@/lib/surveys/builder-errors';

const sent: SurveyDefinition = {
    sections: [
        {
            key: 's_first001',
            title: 'El curso',
            visibleWhen: null,
            questions: [
                {
                    key: 'q_useful01',
                    type: 'yes_no',
                    title: '¿Le fue útil?',
                    required: true,
                },
                {
                    key: 'q_options1',
                    type: 'single_choice',
                    title: '¿Cuál?',
                    required: true,
                    options: ['A', 'A'],
                    allowOther: false,
                },
            ],
        },
    ],
    fields: [{ key: 'f_course01', label: '', required: false }],
    mainQuestionKey: null,
    goal: null,
};

describe('the errors of a save', () => {
    it('puts each error on the question, section or field it was sent as', () => {
        expect(
            errorsByKey(
                {
                    'definition.sections.0.questions.1.options':
                        'Hay opciones repetidas.',
                    'definition.sections.0.title': 'Escribe el texto.',
                    'definition.sections.0.visibleWhen.equals':
                        'Elige una respuesta de esa pregunta.',
                    'definition.fields.0.label': 'Escribe el texto.',
                    'definition.sections': 'Agrega al menos una sección.',
                    definition: 'La encuesta tiene más de 60 preguntas.',
                    name: 'Otro campo',
                },
                sent,
            ),
        ).toEqual({
            q_options1: ['Hay opciones repetidas.'],
            s_first001: [
                'Escribe el texto.',
                'Elige una respuesta de esa pregunta.',
            ],
            f_course01: ['Escribe el texto.'],
            definition: [
                'Agrega al menos una sección.',
                'La encuesta tiene más de 60 preguntas.',
            ],
        });
    });

    it('keeps on the whole survey an error of something no longer there', () => {
        expect(
            errorsByKey(
                {
                    'definition.sections.4.questions.0.title':
                        'Escribe el texto.',
                },
                sent,
            ),
        ).toEqual({ definition: ['Escribe el texto.'] });
    });

    it('puts the errors of the main question and its goal on «Indicador principal»', () => {
        expect(
            errorsByKey(
                {
                    'definition.mainQuestionKey':
                        'Elige una pregunta de recomendación, escala o matriz.',
                    'definition.goal': 'La meta va de 0 a 100 % favorable.',
                },
                sent,
            ),
        ).toEqual({
            main: [
                'Elige una pregunta de recomendación, escala o matriz.',
                'La meta va de 0 a 100 % favorable.',
            ],
        });
    });
});
