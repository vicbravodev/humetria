import { describe, expect, it } from 'vite-plus/test';
import {
    addChoice,
    applicationPayload,
    audienceProblem,
    formProblem,
    initialApplication,
    removeChoice,
} from '@/lib/surveys/new-application';

const today = '2026-12-03';

describe('a new application', () => {
    it('starts as an open link of one day, from today, for everyone', () => {
        expect(initialApplication(today)).toEqual({
            name: '',
            expected: '',
            dates: { from: today, to: today },
            entry: 'open_link',
            values: {},
            everyone: true,
            centers: [],
            areas: [],
        });
    });

    it('sends an open link with its trimmed fields and no audience', () => {
        const state = {
            ...initialApplication(today),
            name: 'Seguridad en almacén',
            expected: ' 30 ',
            dates: { from: today, to: '2026-12-05' },
            values: { f_course01: ' Montacargas ', f_teacher1: '  ' },
        };

        expect(applicationPayload(state, true)).toEqual({
            name: 'Seguridad en almacén',
            entry: 'open_link',
            opens_on: today,
            closes_on: '2026-12-05',
            expected_count: 30,
            field_values: { f_course01: 'Montacargas' },
            audience: null,
            launch: true,
        });
    });

    it('sends no expected count when none was written', () => {
        expect(
            applicationPayload(initialApplication(today), false).expected_count,
        ).toBeNull();
    });

    it('sends the whole company as an audience without centers nor areas', () => {
        const state = {
            ...initialApplication(today),
            entry: 'roster' as const,
            centers: [{ value: 'c1', label: 'Planta' }],
        };

        expect(applicationPayload(state, false).audience).toEqual({
            work_center_ids: [],
            area_ids: [],
        });
    });

    it('sends the chosen centers and areas of a roster', () => {
        const state = {
            ...initialApplication(today),
            entry: 'roster' as const,
            everyone: false,
            centers: [{ value: 'c1', label: 'Planta' }],
            areas: [{ value: 'a1', label: 'Almacén' }],
        };

        expect(applicationPayload(state, false).audience).toEqual({
            work_center_ids: ['c1'],
            area_ids: ['a1'],
        });
    });

    it('asks for a center or an area when the roster is not everyone', () => {
        const some = {
            ...initialApplication(today),
            entry: 'roster' as const,
            everyone: false,
        };

        expect(audienceProblem(some)).toBe(
            'Elige al menos un centro o un área.',
        );
        expect(
            audienceProblem({ ...some, areas: [{ value: 'a', label: 'A' }] }),
        ).toBeNull();
        expect(audienceProblem({ ...some, everyone: true })).toBeNull();
        expect(audienceProblem({ ...some, entry: 'open_link' })).toBeNull();
    });

    it('adds a choice once and takes it away', () => {
        const planta = { value: 'c1', label: 'Planta' };
        const chosen = addChoice(addChoice([], planta), planta);

        expect(chosen).toEqual([planta]);
        expect(removeChoice(chosen, 'c1')).toEqual([]);
    });

    it('says what went wrong where the form has no field for it', () => {
        expect(formProblem({ definition: 'Sin preguntas.' })).toBe(
            'Sin preguntas.',
        );
        expect(formProblem({ status: 'Ya se lanzó.' })).toBe('Ya se lanzó.');
        expect(formProblem({ field_values: 'No hay ese campo.' })).toBe(
            'No hay ese campo.',
        );
        expect(formProblem({ name: 'Falta.' })).toBeUndefined();
    });
});
