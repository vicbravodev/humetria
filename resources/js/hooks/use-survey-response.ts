import type { RequestPayload } from '@inertiajs/core';
import { router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { afterRender, revealFirstError } from '@/lib/focus';
import { answerPayload, sectionIssues } from '@/lib/survey-answers';
import type { Answer, Answers, OtherTexts } from '@/lib/survey-answers';
import { visibleSections } from '@/lib/survey-definition';
import type { Section, SurveyDefinition } from '@/lib/survey-definition';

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

/** Sends the whole survey once, keeping the screen as it is while it goes. */
function postAnswers(
    url: string,
    data: RequestPayload,
    on: {
        sending: (sending: boolean) => void;
        refused: (errors: Record<string, string>) => void;
    },
): void {
    router.post(url, data, {
        preserveState: true,
        onStart: () => on.sending(true),
        onFinish: () => on.sending(false),
        onError: on.refused,
    });
}

/**
 * A person answering a survey: the welcome (with the name, when it asks for it), then one section per screen among the
 * ones their answers show, «Siguiente» and «Atrás», and all of it sent once at the end. Everything lives only in memory:
 * an open link is one address for a whole plant, often on a shared phone, so nothing is left on the device. Nothing moves
 * on by itself.
 */
export function useSurveyResponse(
    definition: SurveyDefinition,
    submitUrl: string,
    askName: boolean,
) {
    const errors = usePage().props.errors;
    const [answers, setAnswers] = useState<Answers>({});
    const [others, setOthers] = useState<OtherTexts>({});
    const [name, setName] = useState('');
    const [current, setCurrent] = useState<string | null>(null);
    const [issues, setIssues] = useState<Record<string, string>>({});
    const [sending, setSending] = useState(false);

    const shown = visibleSections(definition, answers);
    const sections = definition.sections.filter((section) =>
        shown.includes(section.key),
    );
    const index = sections.findIndex((section) => section.key === current);
    const section: Section | undefined = sections[index];

    function moveTo(key: string | null): void {
        setIssues({});
        setCurrent(key);
        window.scrollTo({ top: 0 });
    }

    function send(): void {
        postAnswers(
            submitUrl,
            {
                answers: answerPayload(definition, answers, others),
                respondent_name: askName ? name : null,
            },
            {
                sending: setSending,
                // What the server refused takes the person to where it is.
                refused: (refused) => {
                    const target = sectionOfError(definition, refused);
                    if (target !== undefined) {
                        moveTo(target);
                    }
                },
            },
        );
    }

    function next(): void {
        if (section === undefined) {
            if (askName && name.trim() === '') {
                setIssues({ respondent_name: NAME_MISSING });

                return;
            }
            moveTo(sections[0]?.key ?? null);

            return;
        }
        const found = sectionIssues(section, answers, others);
        if (Object.keys(found).length > 0) {
            setIssues(found);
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

    function forget(key: string): void {
        const { [key]: _gone, ...rest } = issues;
        setIssues(rest);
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
        errorOf: (key: string): string | undefined =>
            issues[key] ??
            errors[key === 'respondent_name' ? key : `answers.${key}`],
        answer: (key: string, value: Answer) => {
            setAnswers((before) => ({ ...before, [key]: value }));
            forget(key);
        },
        writeOther: (key: string, text: string) => {
            setOthers((before) => ({ ...before, [key]: text }));
            forget(key);
        },
        writeName: (text: string) => {
            setName(text);
            forget('respondent_name');
        },
        next,
        back,
    };
}

export type SurveyResponse = ReturnType<typeof useSurveyResponse>;
