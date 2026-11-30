import type { SurveyDefinition, VisibilityRule } from '@/lib/survey-definition';
import { ruleAnswers, ruleCandidates } from '@/lib/surveys/builder-rules';

/** Why a rule stopped holding after an edit; null when it still could (the person took it away). */
function why(
    after: SurveyDefinition,
    sectionKey: string,
    rule: VisibilityRule,
) {
    const all = after.sections.flatMap((section) => section.questions);
    const question = ruleCandidates(after, sectionKey).find(
        (candidate) => candidate.key === rule.questionKey,
    );
    if (!all.some((candidate) => candidate.key === rule.questionKey)) {
        return 'se quitó la pregunta que usaba';
    }
    if (question === undefined) {
        return 'su pregunta ya no está en una sección anterior';
    }

    return (ruleAnswers(question) ?? []).some(
        (answer) => answer.value === rule.equals,
    )
        ? null
        : 'ya no existe la respuesta que esperaba';
}

/**
 * The rules an edit took away on its own (a question moved after its section, taken away, or without the answer the
 * rule waited for), by the key of their section, with what the person is told. A rule the person took away, or one of a
 * section taken away, says nothing.
 */
export function droppedRules(
    before: SurveyDefinition,
    after: SurveyDefinition,
): Record<string, string> {
    const dropped: Record<string, string> = {};
    after.sections.forEach((section, index) => {
        const rule = before.sections.find(
            (s) => s.key === section.key,
        )?.visibleWhen;
        const reason =
            rule === null || rule === undefined || section.visibleWhen !== null
                ? null
                : why(after, section.key, rule);
        if (reason !== null) {
            dropped[section.key] =
                `Se quitó la regla de la sección ${index + 1} porque ${reason}.`;
        }
    });

    return dropped;
}
