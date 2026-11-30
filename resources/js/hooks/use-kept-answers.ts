import { useEffect, useState } from 'react';
import type { Answers } from '@/lib/survey-answers';
import type { SurveyDefinition } from '@/lib/survey-definition';
import {
    keptAnswers,
    keptAnswersKey,
    readKeptAnswers,
} from '@/lib/survey-kept-answers';
import type { RespondProps } from '@/types/survey-respond';

/**
 * What the person marked on a survey. On a personal link (`key`) it also waits on their phone, so a reload, a discarded tab
 * or a lost signal keeps it, as Clima y pulso does; what they write never does. An open link or a tablet (`key` null) keeps
 * it only in memory: a shared phone or tablet must leave nothing behind.
 */
export function useKeptAnswers(
    key: string | null,
    definition: SurveyDefinition,
) {
    const [answers, setAnswers] = useState<Answers>(() =>
        key === null
            ? {}
            : readKeptAnswers(window.localStorage.getItem(key), definition),
    );

    useEffect(() => {
        if (key !== null) {
            window.localStorage.setItem(
                key,
                JSON.stringify(keptAnswers(definition, answers)),
            );
        }
    }, [key, definition, answers]);

    return { answers, setAnswers };
}

/** A personal link that no longer takes answers (sent, answered elsewhere, closed) forgets what waited on the phone. */
export function useForgetKeptAnswers(
    survey: Pick<RespondProps, 'personal' | 'state' | 'submitUrl'>,
): void {
    const forget = survey.personal && survey.state !== 'answering';

    useEffect(() => {
        if (forget) {
            window.localStorage.removeItem(keptAnswersKey(survey.submitUrl));
        }
    }, [forget, survey.submitUrl]);
}
