import type { SurveyDefinition } from '@/lib/survey-definition';

/** Every key a definition holds: of its sections, its questions and its fields. */
export function keysOf(definition: SurveyDefinition): Set<string> {
    return new Set([
        ...definition.sections.flatMap((section) => [
            section.key,
            ...section.questions.map((question) => question.key),
        ]),
        ...definition.fields.map((field) => field.key),
    ]);
}
