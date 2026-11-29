import type { SurveyDefinition } from '@/lib/survey-definition';
import { droppedRules } from '@/lib/surveys/builder-dropped';
import { withValidMain } from '@/lib/surveys/builder-main';

/** What the builder holds while editing: the definition and the rules the last change took away on its own. */
export type BuilderState = {
    definition: SurveyDefinition;
    dropped: Record<string, string>;
};

/**
 * The state after one change, worked out from the state it is given (as a functional update), so two changes before a
 * render never lose one another. A main question taken away (or a goal with no main question left) goes with it.
 */
export function edited(
    state: BuilderState,
    change: (definition: SurveyDefinition) => SurveyDefinition,
): BuilderState {
    const definition = withValidMain(
        state.definition,
        change(state.definition),
    );

    return { definition, dropped: droppedRules(state.definition, definition) };
}
