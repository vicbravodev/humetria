import { useState } from 'react';
import { useSave } from '@/hooks/use-save';
import type { SurveyDefinition } from '@/lib/survey-definition';
import { edited } from '@/lib/surveys/builder-edit';
import type { BuilderState } from '@/lib/surveys/builder-edit';
import { errorsByKey } from '@/lib/surveys/builder-errors';

/**
 * The definition the builder edits, kept here until «Guardar» sends it whole (as JSON, never on its own): each change goes
 * through a function of lib/surveys/builder. The errors of a save land on the key each part was sent as.
 */
export function useSurveyBuilder(initial: SurveyDefinition, saveUrl: string) {
    // The definition and the rules the last change took away on its own (the person is told next to the section).
    const [state, setState] = useState<BuilderState>({
        definition: initial,
        dropped: {},
    });
    const { definition, dropped } = state;
    const [changed, setChanged] = useState(false);
    const [sent, setSent] = useState<SurveyDefinition>(initial);
    const saving = useSave({ preserveState: true });

    return {
        definition,
        changed,
        saving: saving.processing,
        failed: saving.failed,
        errors: errorsByKey(saving.errors, sent),
        dropped,
        apply: (change: (current: SurveyDefinition) => SurveyDefinition) => {
            // A functional update: two changes before a render never lose one another.
            setState((current) => edited(current, change));
            setChanged(true);
        },
        save: () => {
            setSent(definition);
            saving.save(saveUrl, { definition }, () => setChanged(false));
        },
        retry: saving.retry,
        discard: () => {
            setState({ definition: initial, dropped: {} });
            setChanged(false);
        },
    };
}
