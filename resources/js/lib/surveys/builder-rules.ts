import type {
    Question,
    Section,
    SurveyDefinition,
    VisibilityRule,
} from '@/lib/survey-definition';

/** The answers a rule may wait for on a question, or null when the question cannot carry a rule. */
export function ruleAnswers(
    question: Question,
): { value: string; label: string }[] | null {
    if (question.type === 'yes_no') {
        return [
            { value: 'yes', label: 'Sí' },
            { value: 'no', label: 'No' },
        ];
    }

    return question.type === 'single_choice'
        ? question.options.map((option) => ({ value: option, label: option }))
        : null;
}

/** The questions of the sections before this one that a rule of it may use: single choice or yes/no. */
export function ruleCandidates(
    definition: SurveyDefinition,
    sectionKey: string,
): Question[] {
    const index = definition.sections.findIndex(
        (section) => section.key === sectionKey,
    );

    return definition.sections
        .slice(0, Math.max(index, 0))
        .flatMap((section) => section.questions)
        .filter((question) => ruleAnswers(question) !== null);
}

function ruleHolds(
    rule: VisibilityRule,
    candidates: readonly Question[],
): boolean {
    const question = candidates.find((q) => q.key === rule.questionKey);
    const answers = question === undefined ? null : ruleAnswers(question);

    return (
        answers !== null &&
        answers.some((answer) => answer.value === rule.equals)
    );
}

/**
 * The definition with every rule that no longer holds taken away: its question was moved after the section, taken away,
 * changed type, or lost the answer the rule waited for.
 */
export function withValidRules(definition: SurveyDefinition): SurveyDefinition {
    return {
        ...definition,
        sections: definition.sections.map((section) => {
            const rule = section.visibleWhen;

            return rule === null ||
                ruleHolds(rule, ruleCandidates(definition, section.key))
                ? section
                : { ...section, visibleWhen: null };
        }),
    };
}

export function setRule(
    definition: SurveyDefinition,
    sectionKey: string,
    rule: VisibilityRule | null,
): SurveyDefinition {
    return {
        ...definition,
        sections: definition.sections.map((section) =>
            section.key === sectionKey
                ? { ...section, visibleWhen: rule }
                : section,
        ),
    };
}

/** Swaps an item with its neighbor (`step` −1 up, 1 down); at either end it stays. */
export function swapped<T>(items: readonly T[], index: number, step: -1 | 1) {
    const target = index + step;
    if (index < 0 || target < 0 || target >= items.length) {
        return [...items];
    }
    const next = [...items];
    const [moved] = next.splice(index, 1);
    if (moved !== undefined) {
        next.splice(target, 0, moved);
    }

    return next;
}

export function moveSection(
    definition: SurveyDefinition,
    sectionKey: string,
    step: -1 | 1,
): SurveyDefinition {
    const index = definition.sections.findIndex(
        (section) => section.key === sectionKey,
    );

    return withValidRules({
        ...definition,
        sections: swapped(definition.sections, index, step),
    });
}

export function updateSection(
    definition: SurveyDefinition,
    sectionKey: string,
    change: Partial<Pick<Section, 'title'>>,
): SurveyDefinition {
    return {
        ...definition,
        sections: definition.sections.map((section) =>
            section.key === sectionKey ? { ...section, ...change } : section,
        ),
    };
}

export function removeSection(
    definition: SurveyDefinition,
    sectionKey: string,
): SurveyDefinition {
    return withValidRules({
        ...definition,
        sections: definition.sections.filter(
            (section) => section.key !== sectionKey,
        ),
    });
}
