import { describe, expect, it } from 'vite-plus/test';

import {
    applyFinding,
    findingAction,
    withoutPhrase,
} from '@/lib/recruitment/vacancy-findings';
import type { ProfileDraft } from '@/lib/recruitment/vacancy-findings';
import type { VacancyFinding } from '@/types';

const DRAFT: ProfileDraft = {
    description:
        'Buscamos hombre de 25 a 35 años para dar mantenimiento a montacargas.',
    criteria: [
        {
            key: 0,
            id: 'c-1',
            text: 'Constancia DC-3 vigente',
            kind: 'required',
        },
        {
            key: 1,
            id: 'c-2',
            text: 'Excelente presentación',
            kind: 'preferred',
        },
        {
            key: 2,
            id: 'c-3',
            text: 'Manejo de PLC Allen-Bradley',
            kind: 'preferred',
        },
        {
            key: 3,
            id: null,
            text: 'Licencia de manejo tipo B',
            kind: 'preferred',
        },
    ],
};

const finding = (patch: Partial<VacancyFinding>): VacancyFinding => ({
    phrase: null,
    message: 'Un hallazgo.',
    criterionId: null,
    suggestion: null,
    addressed: false,
    ...patch,
});

describe('withoutPhrase', () => {
    it('takes the phrase out whatever its case and blanks, and tidies the spaces left', () => {
        expect(
            withoutPhrase(
                DRAFT.description,
                'buscamos  HOMBRE de 25 a 35 años',
            ),
        ).toBe('para dar mantenimiento a montacargas.');
        expect(
            withoutPhrase(
                'Se busca, hombre joven , para la planta.',
                'hombre joven',
            ),
        ).toBe('Se busca, para la planta.');
    });

    it('never cuts a piece from inside a word', () => {
        expect(withoutPhrase('Mantenimiento y tenimiento', 'tenimiento')).toBe(
            'Mantenimiento y',
        );
    });
});

describe('findingAction', () => {
    it('removes from the description a phrase that is there', () => {
        expect(
            findingAction(finding({ phrase: 'hombre de 25 a 35 años' }), DRAFT),
        ).toEqual({
            kind: 'remove-phrase',
            label: 'Quitar la frase',
            target: 'description',
            phrase: 'hombre de 25 a 35 años',
        });
    });

    it('removes a phrase from the criterion that holds it', () => {
        expect(
            findingAction(finding({ phrase: 'Allen-Bradley' }), DRAFT),
        ).toEqual({
            kind: 'remove-phrase',
            label: 'Quitar la frase',
            target: 2,
            phrase: 'Allen-Bradley',
        });
    });

    it('rewrites a criterion with the suggestion of the AI', () => {
        expect(
            findingAction(
                finding({
                    criterionId: 'c-2',
                    suggestion: 'Sigue el protocolo de seguridad',
                }),
                DRAFT,
            ),
        ).toEqual({
            kind: 'rewrite',
            label: 'Reescribir criterio',
            key: 1,
            text: 'Sigue el protocolo de seguridad',
        });
    });

    it('removes a criterion a gap is about, when there is no rewrite', () => {
        expect(findingAction(finding({ criterionId: 'c-3' }), DRAFT)).toEqual({
            kind: 'remove-criterion',
            label: 'Quitar criterio',
            key: 2,
        });
    });

    it('offers nothing when the phrase or the criterion is no longer in the form, or for a plain gap', () => {
        expect(
            findingAction(finding({ phrase: 'Se busca mujer' }), DRAFT),
        ).toBeNull();
        expect(
            findingAction(finding({ criterionId: 'gone' }), DRAFT),
        ).toBeNull();
        expect(findingAction(finding({}), DRAFT)).toBeNull();
        expect(
            findingAction(
                finding({ phrase: 'hombre de 25', addressed: true }),
                DRAFT,
            ),
        ).toBeNull();
    });
});

describe('applyFinding', () => {
    it('changes only the form, field by field', () => {
        expect(
            applyFinding(DRAFT, {
                kind: 'remove-phrase',
                label: 'Quitar la frase',
                target: 'description',
                phrase: 'Buscamos hombre de 25 a 35 años',
            }).description,
        ).toBe('para dar mantenimiento a montacargas.');
        expect(
            applyFinding(DRAFT, {
                kind: 'remove-phrase',
                label: 'Quitar la frase',
                target: 2,
                phrase: 'Allen-Bradley',
            }).criteria[2]?.text,
        ).toBe('Manejo de PLC');
        expect(
            applyFinding(DRAFT, {
                kind: 'rewrite',
                label: 'Reescribir criterio',
                key: 1,
                text: 'Sigue el protocolo',
            }).criteria[1],
        ).toEqual({
            key: 1,
            id: 'c-2',
            text: 'Sigue el protocolo',
            kind: 'preferred',
        });
        expect(
            applyFinding(DRAFT, {
                kind: 'remove-criterion',
                label: 'Quitar criterio',
                key: 2,
            }).criteria.map((criterion) => criterion.key),
        ).toEqual([0, 1, 3]);
    });

    it('drops a criterion left empty by taking out its phrase', () => {
        expect(
            applyFinding(DRAFT, {
                kind: 'remove-phrase',
                label: 'Quitar la frase',
                target: 1,
                phrase: 'Excelente presentación',
            }).criteria.map((criterion) => criterion.key),
        ).toEqual([0, 2, 3]);
    });
});
