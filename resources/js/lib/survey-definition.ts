import type { Result } from '@/lib/result';
import { parseMain, resolveMain } from '@/lib/survey-definition-main';
import type { Main } from '@/lib/survey-definition-main';
import type {
    ParseContext,
    Question,
    SurveyMode,
} from '@/lib/survey-definition-question';
import {
    INVALID_KEY,
    isKey,
    list,
    MALFORMED,
    record,
    REPEATED_KEY,
    text,
} from '@/lib/survey-definition-raw';
import type { Issues } from '@/lib/survey-definition-raw';
import {
    checkRule,
    parseSection,
    rawQuestionKeys,
} from '@/lib/survey-definition-section';
import type { Section } from '@/lib/survey-definition-section';

export type {
    ChoiceQuestion,
    MatrixQuestion,
    NumberQuestion,
    PlainQuestion,
    Question,
    QuestionType,
    ScaleQuestion,
    SurveyMode,
} from '@/lib/survey-definition-question';
export { allowedIn, QUESTION_TYPES } from '@/lib/survey-definition-question';
export type { Section, VisibilityRule } from '@/lib/survey-definition-section';

/**
 * Mirror of App\Modules\Surveys\Support\Definition\SurveyDefinition for the builder and the survey screens: the same
 * checks and messages, held to the same cases by tests/Fixtures/surveys/definitions.
 */
/** A field each application fills in; a definition saved before `required` existed reads it as false. */
export type ApplicationField = {
    key: string;
    label: string;
    required: boolean;
};
export type SurveyDefinition = {
    sections: Section[];
    fields: ApplicationField[];
} & Main;
export type DefinitionIssue = { path: string; message: string };

const MAX_FIELDS = 5;
const KEY_ALPHABET = '0123456789abcdefghijklmnopqrstuvwxyz';

function claimKey(
    key: string,
    path: string,
    context: { taken: Set<string>; issues: Issues },
): void {
    if (context.taken.has(key)) {
        context.issues.set(path, REPEATED_KEY);
    }
    context.taken.add(key);
}

type SectionsState = {
    earlier: Map<string, Question>;
    unreadable: Set<string>;
    taken: Set<string>;
};

function addSection(
    section: Section,
    path: string,
    context: ParseContext & SectionsState,
): void {
    const { earlier, unreadable, issues } = context;
    const rule = section.visibleWhen;
    // A rule on a question that already has its own error says nothing new.
    if (rule !== null && !unreadable.has(rule.questionKey)) {
        checkRule(rule, `${path}.visibleWhen`, { earlier, issues });
    }
    claimKey(section.key, `${path}.key`, { taken: context.taken, issues });
    section.questions.forEach((question, index) => {
        if (earlier.has(question.key)) {
            issues.set(`${path}.questions.${index}.key`, REPEATED_KEY);
        }
        earlier.set(question.key, earlier.get(question.key) ?? question);
    });
}

function parseSections(value: unknown, context: ParseContext): Section[] {
    const rawSections = list(value);
    if (rawSections === null || rawSections.length === 0) {
        context.issues.set(
            'sections',
            rawSections === null ? MALFORMED : 'Agrega al menos una sección.',
        );

        return [];
    }

    const sections: Section[] = [];
    const state: SectionsState = {
        earlier: new Map(),
        unreadable: new Set(),
        taken: new Set(),
    };
    rawSections.forEach((rawSection, index) => {
        const path = `sections.${index}`;
        const section = parseSection(rawSection, path, context);
        if (section !== null) {
            addSection(section, path, { ...context, ...state });
            sections.push(section);
        }
        rawQuestionKeys(rawSection)
            .filter((key) => !state.earlier.has(key))
            .forEach((key) => state.unreadable.add(key));
    });

    return sections;
}

function parseField(
    value: unknown,
    path: string,
    issues: Issues,
): ApplicationField | null {
    const raw = record(value);
    if (raw === null) {
        issues.set(path, MALFORMED);

        return null;
    }
    const key = raw['key'];
    const label = text(raw['label']);
    const required = raw['required'] ?? false;
    if (!isKey(key, 'f')) {
        issues.set(`${path}.key`, INVALID_KEY);
    }
    if (label === null) {
        issues.set(`${path}.label`, 'Escribe el texto.');
    }
    if (typeof required !== 'boolean') {
        issues.set(`${path}.required`, MALFORMED);
    }

    return isKey(key, 'f') && label !== null && typeof required === 'boolean'
        ? { key, label, required }
        : null;
}

function parseFields(value: unknown, issues: Issues): ApplicationField[] {
    const rawFields = list(value);
    if (rawFields === null || rawFields.length > MAX_FIELDS) {
        issues.set(
            'fields',
            rawFields === null ? MALFORMED : 'Puedes agregar hasta 5 campos.',
        );

        return [];
    }

    const fields: ApplicationField[] = [];
    const taken = new Set<string>();
    rawFields.forEach((rawField, index) => {
        const field = parseField(rawField, `fields.${index}`, issues);
        if (field !== null) {
            claimKey(field.key, `fields.${index}.key`, { taken, issues });
            fields.push(field);
        }
    });

    return fields;
}

/** Reads a definition whole against the survey's mode: the definition, or every issue by field path. */
export function parseDefinition(
    raw: unknown,
    mode: SurveyMode,
): Result<SurveyDefinition, DefinitionIssue[]> {
    const issues: Issues = new Map();
    const definition = record(raw);
    const sections = parseSections(definition?.['sections'], { mode, issues });
    // A main question or goal on questions that have their own issues says nothing new.
    const main: Main =
        issues.size === 0
            ? parseMain(definition ?? {}, sections, issues)
            : { mainQuestionKey: null, goal: null };
    const fields = parseFields(definition?.['fields'], issues);

    return issues.size === 0
        ? { ok: true, value: { sections, fields, ...main } }
        : {
              ok: false,
              error: [...issues].map(([path, message]) => ({ path, message })),
          };
}

/** The question the results lead with: the one chosen, or the first recommendation; null without either. */
export function mainQuestion(definition: SurveyDefinition): Question | null {
    return resolveMain(
        definition.sections.flatMap((section) => section.questions),
        definition.mainQuestionKey,
    );
}

/**
 * The keys of the sections these answers show, in order. A rule holds only when the section of its question is shown
 * too: an answer left in a hidden section shows nothing.
 */
export function visibleSections(
    definition: SurveyDefinition,
    answers: Readonly<Record<string, unknown>>,
): string[] {
    const shown = new Set<string>();

    return definition.sections
        .filter((section) => {
            const rule = section.visibleWhen;
            const visible =
                rule === null ||
                (shown.has(rule.questionKey) &&
                    answers[rule.questionKey] === rule.equals);
            if (visible) {
                section.questions.forEach((question) =>
                    shown.add(question.key),
                );
            }

            return visible;
        })
        .map((section) => section.key);
}

function randomKeyCharacter(): string {
    return KEY_ALPHABET.charAt(Math.floor(Math.random() * KEY_ALPHABET.length));
}

/** A new key of a section, a question or a field: its prefix and 8 characters in [a-z0-9], not in `existing` yet. */
export function newKey(
    prefix: 's' | 'q' | 'f',
    existing: ReadonlySet<string>,
): string {
    for (;;) {
        const key = `${prefix}_${Array.from({ length: 8 }, randomKeyCharacter).join('')}`;
        if (!existing.has(key)) {
            return key;
        }
    }
}

/** A new question key, q_ and 8 characters in [a-z0-9], that the definition does not have yet. */
export function newQuestionKey(existing: ReadonlySet<string>): string {
    return newKey('q', existing);
}
