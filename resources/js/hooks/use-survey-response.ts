import type { RequestPayload } from '@inertiajs/core';
import { router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { useKeptAnswers } from '@/hooks/use-kept-answers';
import { useResendWhenOnline } from '@/hooks/use-resend-when-online';
import { afterRender, revealFirstError } from '@/lib/focus';
import { answerPayload, sectionIssues } from '@/lib/survey-answers';
import type { Answer, OtherTexts } from '@/lib/survey-answers';
import { visibleSections } from '@/lib/survey-definition';
import type { Section, SurveyDefinition } from '@/lib/survey-definition';
import { keptAnswersKey } from '@/lib/survey-kept-answers';
import type { RespondProps } from '@/types/survey-respond';

const NAME_MISSING = 'Escriba su nombre.';

/** The section holding the first error the server sent back, or null for the name (the welcome). */
function sectionOfError(
    definition: SurveyDefinition,
    errors: Record<string, string>,
): string | null | undefined {
    const first = Object.keys(errors)[0];
    if (first === undefined) {
        return undefined;
    }
    const key = first.replace(/^answers\./, '');

    return (
        definition.sections.find((section) =>
            section.questions.some((question) => question.key === key),
        )?.key ?? null
    );
}

/** What the server refused takes the person to where it is: the section of its first error, or the welcome for the name. */
function goToRefused(
    definition: SurveyDefinition,
    moveTo: (key: string | null) => void,
) {
    return (errors: Record<string, string>): void => {
        const target = sectionOfError(definition, errors);
        if (target !== undefined) {
            moveTo(target);
        }
    };
}

/**
 * What is wrong beside each question: what «Siguiente» found on the section on screen, else what the server refused at the
 * last send, until the person changes that answer (a refusal already corrected no longer shows, nor takes the focus).
 */
function useIssues() {
    const errors = usePage().props.errors;
    const [found, setFound] = useState<Record<string, string>>({});
    const [changed, setChanged] = useState<ReadonlySet<string>>(new Set());

    return {
        found: setFound,
        sent: () => setChanged(new Set()),
        forget: (key: string) => {
            setFound(({ [key]: _gone, ...rest }) => rest);
            setChanged((before) => new Set(before).add(key));
        },
        errorOf: (key: string): string | undefined =>
            found[key] ??
            (changed.has(key)
                ? undefined
                : errors[key === 'respondent_name' ? key : `answers.${key}`]),
    };
}

/** Sends the whole survey once, keeping the screen as it is while it goes; `offline` when it found no network. */
function postAnswers(
    url: string,
    data: RequestPayload,
    on: {
        sending: (sending: boolean) => void;
        refused: (errors: Record<string, string>) => void;
        offline: () => boolean;
        answered: () => void;
    },
): void {
    router.post(url, data, {
        preserveState: true,
        onStart: () => on.sending(true),
        onFinish: () => on.sending(false),
        onSuccess: on.answered,
        onError: (errors) => {
            on.answered();
            on.refused(errors);
        },
        onNetworkError: on.offline,
    });
}

/**
 * A person answering a survey: the welcome (with the name, when it asks for it), then one section per screen among the
 * ones their answers show, «Siguiente» and «Atrás», and all of it sent once at the end. What the person marks on a personal
 * link also waits on their phone (useKeptAnswers); the rest, and everything of an open link or a tablet, lives only in
 * memory: an open link is one address for a whole plant, often on a shared phone. Nothing moves on by itself. A send that
 * finds no network says so (`offline`); only the personal link goes again by itself when the network is back (it serves
 * once): on an open link or a tablet a request that arrived but lost its answer would count twice, so the person sends again.
 */
export function useSurveyResponse(
    definition: SurveyDefinition,
    survey: Pick<RespondProps, 'submitUrl' | 'askName' | 'personal'>,
) {
    const { answers, setAnswers } = useKeptAnswers(
        survey.personal ? keptAnswersKey(survey.submitUrl) : null,
        definition,
    );
    const [others, setOthers] = useState<OtherTexts>({});
    const [name, setName] = useState('');
    const [current, setCurrent] = useState<string | null>(null);
    const issues = useIssues();
    const [sending, setSending] = useState(false);
    const offline = useResendWhenOnline(() => survey.personal && send());

    const shown = visibleSections(definition, answers);
    const sections = definition.sections.filter((section) =>
        shown.includes(section.key),
    );
    const index = sections.findIndex((section) => section.key === current);
    const section: Section | undefined = sections[index];

    function moveTo(key: string | null): void {
        issues.found({});
        setCurrent(key);
        window.scrollTo({ top: 0 });
    }

    function send(): void {
        issues.sent();
        postAnswers(
            survey.submitUrl,
            {
                answers: answerPayload(definition, answers, others),
                respondent_name: survey.askName ? name : null,
            },
            {
                sending: setSending,
                offline: offline.failed,
                answered: offline.sent,
                refused: goToRefused(definition, moveTo),
            },
        );
    }

    function next(): void {
        if (section === undefined) {
            if (survey.askName && name.trim() === '') {
                issues.found({ respondent_name: NAME_MISSING });

                return;
            }
            moveTo(sections[0]?.key ?? null);

            return;
        }
        const found = sectionIssues(section, answers, others);
        if (Object.keys(found).length > 0) {
            issues.found(found);
            // On a phone «Siguiente» stays at the bottom while what is missing may be far up or down.
            afterRender(() => revealFirstError(document));

            return;
        }
        const following = sections[index + 1];
        if (following === undefined) {
            send();
        } else {
            moveTo(following.key);
        }
    }

    function back(): void {
        moveTo(index <= 0 ? null : (sections[index - 1]?.key ?? null));
    }

    return {
        answers,
        others,
        name,
        section,
        shown: sections,
        position: index + 1,
        total: sections.length,
        last: index === sections.length - 1,
        sending,
        offline: offline.waiting,
        errorOf: issues.errorOf,
        answer: (key: string, value: Answer) => {
            setAnswers((before) => ({ ...before, [key]: value }));
            issues.forget(key);
        },
        writeOther: (key: string, text: string) => {
            setOthers((before) => ({ ...before, [key]: text }));
            issues.forget(key);
        },
        writeName: (text: string) => {
            setName(text);
            issues.forget('respondent_name');
        },
        next,
        back,
    };
}

export type SurveyResponse = ReturnType<typeof useSurveyResponse>;
