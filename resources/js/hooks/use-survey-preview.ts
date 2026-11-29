import { useState } from 'react';
import { visibleSections } from '@/lib/survey-definition';
import type { SurveyDefinition } from '@/lib/survey-definition';

/**
 * Where the preview of the builder stands: the answers given in it, the sections they show (visibleSections) and the
 * one on screen.
 */
export function useSurveyPreview(definition: SurveyDefinition) {
    const [answers, setAnswers] = useState<Record<string, string | string[]>>(
        {},
    );
    const [chosen, setChosen] = useState<string | null>(null);
    const [moved, setMoved] = useState(false);
    const visible = visibleSections(definition, answers);
    const current =
        chosen !== null && visible.includes(chosen)
            ? chosen
            : (visible[0] ?? null);

    return {
        answers,
        visible,
        current,
        at: current === null ? -1 : visible.indexOf(current),
        section: definition.sections.find((s) => s.key === current),
        /** Whether the person moved between sections, so the one on screen takes the focus. */
        moved,
        answer: (key: string, value: string | string[]) =>
            setAnswers({ ...answers, [key]: value }),
        go: (key: string | undefined) => {
            if (key !== undefined) {
                setMoved(true);
                setChosen(key);
            }
        },
    };
}
