import { useState } from 'react';
import { questionNumbers } from '@/lib/survey-answers';
import type { Answer, OtherTexts } from '@/lib/survey-answers';
import { visibleSections } from '@/lib/survey-definition';
import type { SurveyDefinition } from '@/lib/survey-definition';

/**
 * Where the preview of the builder stands: the answers given in it, the sections they show (visibleSections) and the
 * one on screen.
 */
export function useSurveyPreview(definition: SurveyDefinition) {
    const [answers, setAnswers] = useState<Readonly<Record<string, Answer>>>(
        {},
    );
    const [others, setOthers] = useState<OtherTexts>({});
    const [chosen, setChosen] = useState<string | null>(null);
    const [moves, setMoves] = useState(0);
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
        /** The number of each question of the section on screen, counted over the sections shown, as the survey does. */
        numbers: questionNumbers(
            definition.sections.filter((s) => visible.includes(s.key)),
            current ?? '',
        ),
        /**
         * How many times the person moved through the preview: each move, and only a move (never a change in the
         * editor that shows another section), takes the focus to the title of the section on screen.
         */
        moves,
        answer: (key: string, value: Answer) =>
            setAnswers({ ...answers, [key]: value }),
        others,
        writeOther: (key: string, text: string) =>
            setOthers({ ...others, [key]: text }),
        go: (key: string | undefined) => {
            if (key !== undefined) {
                setMoves((count) => count + 1);
                setChosen(key);
            }
        },
    };
}
