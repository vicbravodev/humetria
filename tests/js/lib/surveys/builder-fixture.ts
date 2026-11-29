import type { SurveyDefinition } from '@/lib/survey-definition';

/** Two sections, the second shown only when the instructor question says «No», and one field. */
export function definition(): SurveyDefinition {
    return {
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
                        key: 'q_teacher1',
                        type: 'single_choice',
                        title: '¿Tomaría otro curso con este instructor?',
                        required: true,
                        options: ['Sí', 'Tal vez', 'No'],
                        allowOther: false,
                    },
                ],
            },
            {
                key: 's_second01',
                title: 'Lo que cambiaría',
                visibleWhen: { questionKey: 'q_teacher1', equals: 'No' },
                questions: [
                    {
                        key: 'q_change01',
                        type: 'long_text',
                        title: '¿Qué cambiaría?',
                        required: false,
                    },
                ],
            },
        ],
        fields: [{ key: 'f_course01', label: 'Curso', required: false }],
        mainQuestionKey: null,
        goal: null,
    };
}
