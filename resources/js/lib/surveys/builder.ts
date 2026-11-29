import { newKey } from '@/lib/survey-definition';
import type {
    Question,
    QuestionType,
    Section,
    SurveyDefinition,
} from '@/lib/survey-definition';
import { keysOf } from '@/lib/surveys/builder-keys';
import { swapped, withValidRules } from '@/lib/surveys/builder-rules';

export {
    addField,
    removeField,
    updateField,
} from '@/lib/surveys/builder-fields';
export {
    moveSection,
    removeSection,
    ruleAnswers,
    ruleCandidates,
    setRule,
    updateSection,
} from '@/lib/surveys/builder-rules';

/*
 * What the builder does to a definition, by key and never in place: each change gives a new definition, the rules that
 * stop holding taken away. The server checks the whole of it on Guardar.
 */

const AGREEMENT: [string, string] = ['Nada de acuerdo', 'Muy de acuerdo'];

/** A question of `type` with what it needs to start: two options, two rows, the labels of its scale. */
export function blankQuestion(type: QuestionType, key: string): Question {
    const base = { key, title: '', required: false };
    switch (type) {
        case 'single_choice':
        case 'multiple_choice':
            return {
                ...base,
                type,
                options: ['Opción 1', 'Opción 2'],
                allowOther: false,
            };
        case 'scale':
            return { ...base, type, scaleLabels: AGREEMENT };
        case 'matrix':
            return {
                ...base,
                type,
                rows: ['Afirmación 1', 'Afirmación 2'],
                scaleLabels: AGREEMENT,
            };
        default:
            return { ...base, type };
    }
}

function blankSection(definition: SurveyDefinition): Section {
    return {
        key: newKey('s', keysOf(definition)),
        title: `Sección ${definition.sections.length + 1}`,
        visibleWhen: null,
        questions: [],
    };
}

export function addSection(definition: SurveyDefinition): SurveyDefinition {
    return {
        ...definition,
        sections: [...definition.sections, blankSection(definition)],
    };
}

/** A new question at the end of the last section; the first question opens a first section. */
export function addQuestion(
    definition: SurveyDefinition,
    type: QuestionType,
): SurveyDefinition {
    const withSection =
        definition.sections.length === 0 ? addSection(definition) : definition;
    const question = blankQuestion(type, newKey('q', keysOf(withSection)));
    const last = withSection.sections.length - 1;

    return {
        ...withSection,
        sections: withSection.sections.map((section, index) =>
            index === last
                ? { ...section, questions: [...section.questions, question] }
                : section,
        ),
    };
}

export function updateQuestion(
    definition: SurveyDefinition,
    questionKey: string,
    change: (question: Question) => Question,
): SurveyDefinition {
    return withValidRules({
        ...definition,
        sections: definition.sections.map((section) => ({
            ...section,
            questions: section.questions.map((question) =>
                question.key === questionKey ? change(question) : question,
            ),
        })),
    });
}

/** Renames an option, and the rule that waits for it follows the new text. */
export function renameOption(
    definition: SurveyDefinition,
    { questionKey, index }: { questionKey: string; index: number },
    text: string,
): SurveyDefinition {
    let before: string | undefined;
    const renamed = updateQuestion(definition, questionKey, (question) => {
        if (
            question.type !== 'single_choice' &&
            question.type !== 'multiple_choice'
        ) {
            return question;
        }
        before = question.options[index];

        return {
            ...question,
            options: question.options.map((option, at) =>
                at === index ? text : option,
            ),
        };
    });

    return withValidRules({
        ...renamed,
        sections: definition.sections.map((section, at) => {
            const rule = section.visibleWhen;
            const own = renamed.sections[at] ?? section;

            return rule?.questionKey === questionKey && rule.equals === before
                ? { ...own, visibleWhen: { ...rule, equals: text } }
                : own;
        }),
    });
}

export function removeQuestion(
    definition: SurveyDefinition,
    questionKey: string,
): SurveyDefinition {
    return withValidRules({
        ...definition,
        sections: definition.sections.map((section) => ({
            ...section,
            questions: section.questions.filter((q) => q.key !== questionKey),
        })),
    });
}

/** Where a question is: its section and its place in it; null when the definition does not have it. */
function locate(
    definition: SurveyDefinition,
    questionKey: string,
): { section: number; index: number } | null {
    for (const [section, { questions }] of definition.sections.entries()) {
        const index = questions.findIndex((q) => q.key === questionKey);
        if (index >= 0) {
            return { section, index };
        }
    }

    return null;
}

/** Moves a question up or down; past the edge of its section it goes to the end or start of the neighbor. */
export function moveQuestion(
    definition: SurveyDefinition,
    questionKey: string,
    step: -1 | 1,
): SurveyDefinition {
    const at = locate(definition, questionKey);
    const section = at === null ? undefined : definition.sections[at.section];
    if (at === null || section === undefined) {
        return definition;
    }
    const target = at.index + step;
    if (target >= 0 && target < section.questions.length) {
        const questions = swapped(section.questions, at.index, step);

        return withValidRules({
            ...definition,
            sections: definition.sections.map((s, i) =>
                i === at.section ? { ...s, questions } : s,
            ),
        });
    }

    return acrossSections(definition, at, step);
}

function acrossSections(
    definition: SurveyDefinition,
    at: { section: number; index: number },
    step: -1 | 1,
): SurveyDefinition {
    const neighbor = at.section + step;
    const question = definition.sections[at.section]?.questions[at.index];
    if (question === undefined || definition.sections[neighbor] === undefined) {
        return definition;
    }

    return withValidRules({
        ...definition,
        sections: definition.sections.map((section, i) => {
            if (i === at.section) {
                return {
                    ...section,
                    questions: section.questions.filter((q) => q !== question),
                };
            }

            return i === neighbor
                ? {
                      ...section,
                      questions:
                          step < 0
                              ? [...section.questions, question]
                              : [question, ...section.questions],
                  }
                : section;
        }),
    });
}

/** A copy of a question right after it, with a key of its own. */
export function duplicateQuestion(
    definition: SurveyDefinition,
    questionKey: string,
): SurveyDefinition {
    const key = newKey('q', keysOf(definition));

    return {
        ...definition,
        sections: definition.sections.map((section) => ({
            ...section,
            questions: section.questions.flatMap((question) =>
                question.key === questionKey
                    ? [question, { ...question, key }]
                    : [question],
            ),
        })),
    };
}

/** The number of each question among all of them, across sections; a block of text asks nothing and has none. */
export function questionNumbers(
    definition: SurveyDefinition,
): Record<string, number | null> {
    const questions = definition.sections.flatMap(
        (section) => section.questions,
    );
    const asked = questions.filter((question) => question.type !== 'info');

    return Object.fromEntries(
        questions.map((question) => [
            question.key,
            question.type === 'info' ? null : asked.indexOf(question) + 1,
        ]),
    );
}
