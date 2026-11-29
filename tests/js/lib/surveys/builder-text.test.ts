import { describe, expect, it } from 'vite-plus/test';

import {
    builderStatus,
    numberFrom,
    sizeFact,
} from '@/lib/surveys/builder-text';

describe('the top of the builder', () => {
    it('counts the questions and sections, blocks of text aside', () => {
        expect(
            sizeFact({
                sections: [],
                fields: [],
                mainQuestionKey: null,
                goal: null,
            }),
        ).toBe('0 preguntas en 0 secciones');
        expect(
            sizeFact({
                sections: [
                    {
                        key: 's_aaaaaaaa',
                        title: 'Uno',
                        visibleWhen: null,
                        questions: [
                            {
                                key: 'q_aaaaaaaa',
                                type: 'yes_no',
                                title: '¿Sí?',
                                required: false,
                            },
                            {
                                key: 'q_bbbbbbbb',
                                type: 'info',
                                title: 'Gracias',
                                required: false,
                            },
                        ],
                    },
                ],
                fields: [],
                mainQuestionKey: null,
                goal: null,
            }),
        ).toBe('1 pregunta en 1 sección');
    });

    it('says whether it is only read or has changes to save', () => {
        expect(builderStatus({ editable: false, changed: false })).toEqual({
            label: 'Solo lectura',
            variant: 'outline',
        });
        expect(builderStatus({ editable: true, changed: true })).toEqual({
            label: 'Cambios sin guardar',
            variant: 'secondary',
        });
        expect(builderStatus({ editable: true, changed: false })).toBeNull();
    });
});

describe('a number typed in the builder', () => {
    it('reads what a number input gives, and nothing when it is empty', () => {
        expect(numberFrom('12')).toBe(12);
        expect(numberFrom('-1.5')).toBe(-1.5);
        expect(numberFrom('0')).toBe(0);
        expect(numberFrom('')).toBeNull();
        expect(numberFrom('  ')).toBeNull();
    });
});
