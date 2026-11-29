import { useState } from 'react';
import { useSave } from '@/hooks/use-save';
import type { SurveyDefinition } from '@/lib/survey-definition';
import { droppedRules } from '@/lib/surveys/builder';
import { errorsByKey } from '@/lib/surveys/builder-errors';

/**
 * The definition the builder edits, kept here until «Guardar» sends it whole (as JSON, never on its own): each change goes
 * through a function of lib/surveys/builder. The errors of a save land on the key each part was sent as.
 */
export function useSurveyBuilder(initial: SurveyDefinition, saveUrl: string) {
    const [definition, setDefinition] = useState(initial);
    const [changed, setChanged] = useState(false);
    const [sent, setSent] = useState<SurveyDefinition>(initial);
    // The rules the last change took away on its own, by section: the person is told next to it.
    const [dropped, setDropped] = useState<Record<string, string>>({});
    const saving = useSave({ preserveState: true });

    return {
        definition,
        changed,
        saving: saving.processing,
        failed: saving.failed,
        errors: errorsByKey(saving.errors, sent),
        dropped,
        apply: (change: (current: SurveyDefinition) => SurveyDefinition) => {
            const next = change(definition);
            setDefinition(next);
            setDropped(droppedRules(definition, next));
            setChanged(true);
        },
        save: () => {
            setSent(definition);
            saving.save(saveUrl, { definition }, () => setChanged(false));
        },
        retry: saving.retry,
        discard: () => {
            setDropped({});
            setDefinition(initial);
            setChanged(false);
        },
    };
}
