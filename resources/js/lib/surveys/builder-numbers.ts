import type { SurveyDefinition } from '@/lib/survey-definition';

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
