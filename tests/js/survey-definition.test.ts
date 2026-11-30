import { readdirSync, readFileSync } from 'node:fs';
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';

import type { Result } from '@/lib/result';
import {
    newKey,
    newQuestionKey,
    parseDefinition,
    visibleSections,
} from '@/lib/survey-definition';
import type {
    DefinitionIssue,
    SurveyDefinition,
    SurveyMode,
} from '@/lib/survey-definition';

/*
 * The cases live in tests/Fixtures/surveys/definitions, walked here and by tests/Unit/Surveys/SurveyDefinitionTest.php:
 * the builder and the server cannot disagree on what a valid version is.
 */
const root = new URL('../Fixtures/surveys/definitions/', import.meta.url);

type Fixture = {
    name: string;
    mode: SurveyMode;
    definition: unknown;
    path: string;
    message: string;
    visibility: { answers: Record<string, unknown>; visible: unknown }[];
    canonical: unknown;
};

function isRecord(value: unknown): value is Record<string, unknown> {
    return typeof value === 'object' && value !== null && !Array.isArray(value);
}

function stringOf(value: unknown): string {
    return typeof value === 'string' ? value : '';
}

function visibilityOf(value: unknown): Fixture['visibility'] {
    return (Array.isArray(value) ? value : []).filter(isRecord).map((each) => ({
        answers: isRecord(each['answers']) ? each['answers'] : {},
        visible: each['visible'],
    }));
}

type Kind = 'valid' | 'invalid' | 'legacy';

function fixtures(kind: Kind): Fixture[] {
    return readdirSync(new URL(kind, root)).map((file) => {
        const raw: unknown = JSON.parse(
            readFileSync(new URL(`${kind}/${file}`, root), 'utf8'),
        );
        if (!isRecord(raw)) {
            throw new Error(`${file} is not an object`);
        }

        return {
            name: file.replace('.json', ''),
            mode: raw['mode'] === 'identified' ? 'identified' : 'anonymous',
            definition: raw['definition'],
            path: stringOf(raw['path']),
            message: stringOf(raw['message']),
            visibility: visibilityOf(raw['visibility']),
            canonical: raw['canonical'],
        };
    });
}

function fixture(kind: Kind, name: string): Fixture {
    const found = fixtures(kind).find((each) => each.name === name);
    if (found === undefined) {
        throw new Error(`missing fixture ${name}`);
    }

    return found;
}

function errorsOf(
    result: Result<SurveyDefinition, DefinitionIssue[]>,
): Record<string, string> {
    return result.ok
        ? {}
        : Object.fromEntries(
              result.error.map((issue) => [issue.path, issue.message]),
          );
}

function parsed(name: string): SurveyDefinition {
    const { definition, mode } = fixture('valid', name);
    const result = parseDefinition(definition, mode);
    if (!result.ok) {
        throw new Error(`${name} does not parse`);
    }

    return result.value;
}

function training(): Record<string, unknown> {
    const { definition } = fixture('valid', 'anonymous-training');
    if (!isRecord(definition)) {
        throw new Error('the training fixture is not an object');
    }

    return definition;
}

afterEach(() => {
    vi.restoreAllMocks();
});

describe('parseDefinition', () => {
    it.each(fixtures('valid').map((each) => each.name))(
        'reads the valid fixture %s as it is written',
        (name) => {
            const { definition, mode } = fixture('valid', name);

            expect(parseDefinition(definition, mode)).toEqual({
                ok: true,
                value: definition,
            });
        },
    );

    it.each(fixtures('invalid').map((each) => each.name))(
        'rejects the invalid fixture %s with only its error, at its path',
        (name) => {
            const { definition, mode, path, message } = fixture(
                'invalid',
                name,
            );

            expect(errorsOf(parseDefinition(definition, mode))).toEqual({
                [path]: message,
            });
        },
    );

    it.each(fixtures('legacy').map((each) => each.name))(
        'reads %s, saved before a key existed, with that key’s default',
        (name) => {
            const { definition, mode, canonical } = fixture('legacy', name);

            expect(parseDefinition(definition, mode)).toEqual({
                ok: true,
                value: canonical,
            });
        },
    );

    it('keeps number, date and «Otra» to identified surveys', () => {
        const { definition } = fixture('valid', 'identified-every-extra');

        expect(errorsOf(parseDefinition(definition, 'anonymous'))).toEqual({
            'sections.0.questions.0.type':
                'Este tipo de pregunta solo está disponible en encuestas identificadas.',
            'sections.0.questions.1.type':
                'Este tipo de pregunta solo está disponible en encuestas identificadas.',
            'sections.0.questions.2.allowOther':
                '«Otra» solo está disponible en encuestas identificadas.',
            'sections.0.questions.3.allowOther':
                '«Otra» solo está disponible en encuestas identificadas.',
        });
    });
});

describe('parseDefinition, what people type and what is malformed', () => {
    it('trims what people write, the way PHP trims', () => {
        // The first «¿Cuál prefiere?» and «Presencial» are sections.0.questions.2; the first «Curso», fields.0.
        const raw: unknown = JSON.parse(
            JSON.stringify(training())
                .replace('"¿Cuál prefiere?"', '"  ¿Cuál prefiere?\\n"')
                .replace('"Presencial"', '" Presencial\\u000b"')
                .replace('"Curso"', '"\\u0000Curso\\t"'),
        );

        expect(parseDefinition(raw, 'anonymous')).toEqual({
            ok: true,
            value: training(),
        });
    });

    it('keeps the spaces PHP does not trim', () => {
        const raw: unknown = JSON.parse(
            JSON.stringify(training()).replace('"Curso"', '"Curso\\u00a0"'),
        );
        const result = parseDefinition(raw, 'anonymous');

        expect(result.ok && result.value.fields[0]?.label).toBe('Curso ');
    });

    it('reads a section title that arrives as null as an empty one', () => {
        const raw: unknown = JSON.parse(
            JSON.stringify(training()).replace('"title":""', '"title":null'),
        );

        expect(parseDefinition(raw, 'anonymous')).toEqual({
            ok: true,
            value: training(),
        });
    });

    it.each([
        [
            'sections that are not a list',
            { sections: 'x', fields: [] },
            'sections',
        ],
        [
            'fields that are not a list',
            { ...training(), fields: 'x' },
            'fields',
        ],
        [
            'a section that is not an object',
            { sections: ['x'], fields: [] },
            'sections.0',
        ],
        [
            'a field that is not an object',
            { ...training(), fields: ['x'] },
            'fields.0',
        ],
    ])('rejects %s', (_, raw, path) => {
        expect(errorsOf(parseDefinition(raw, 'anonymous'))).toEqual({
            [path]: 'Formato no válido.',
        });
    });

    it('rejects what is not an object at all', () => {
        expect(errorsOf(parseDefinition('x', 'anonymous'))).toEqual({
            sections: 'Formato no válido.',
            fields: 'Formato no válido.',
        });
    });

    it('reads an empty object as an empty list, as PHP does', () => {
        expect(
            errorsOf(
                parseDefinition({ sections: {}, fields: {} }, 'anonymous'),
            ),
        ).toEqual({ sections: 'Agrega al menos una sección.' });
    });
});

describe('visibleSections', () => {
    it.each(fixtures('valid').map((each) => each.name))(
        'shows the sections of %s whose rule holds, reading only shown sections',
        (name) => {
            const definition = parsed(name);

            for (const { answers, visible } of fixture('valid', name)
                .visibility) {
                expect(visibleSections(definition, answers)).toEqual(visible);
            }
        },
    );
});

describe('newQuestionKey', () => {
    it('makes a key of q_ and 8 characters in [a-z0-9]', () => {
        expect(newQuestionKey(new Set())).toMatch(/^q_[a-z0-9]{8}$/);
    });

    it('never repeats a key the definition already has', () => {
        const random = vi.spyOn(Math, 'random');
        for (let index = 0; index < 8; index++) {
            random.mockReturnValueOnce(0);
        }

        const key = newQuestionKey(new Set(['q_00000000']));

        expect(key).not.toBe('q_00000000');
        expect(key).toMatch(/^q_[a-z0-9]{8}$/);
    });
});

describe('newKey', () => {
    it('makes keys of sections and fields too', () => {
        expect(newKey('s', new Set())).toMatch(/^s_[a-z0-9]{8}$/);
        expect(newKey('f', new Set())).toMatch(/^f_[a-z0-9]{8}$/);
    });

    it('never repeats a key the definition already has', () => {
        const random = vi.spyOn(Math, 'random');
        for (let index = 0; index < 8; index++) {
            random.mockReturnValueOnce(0);
        }

        expect(newKey('s', new Set(['s_00000000']))).not.toBe('s_00000000');
    });
});
