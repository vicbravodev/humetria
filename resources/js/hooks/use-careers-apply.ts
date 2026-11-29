import { useHttp } from '@inertiajs/react';
import { useState } from 'react';

type Payload = Record<string, FormDataEntryValue>;

/** The fields an error can be on: the contact, the CV, each question's answer, the source, the consent and the ticket. */
export type ApplyErrors = Partial<
    Record<
        | 'ticket'
        | 'name'
        | 'email'
        | 'mobile'
        | 'cv'
        | 'source_id'
        | 'consent_process'
        | `answers.${string}`,
        string
    >
>;

/** Why the application did not arrive, besides a field to fix: no connection, a vacancy that closed, too many tries. */
export type ApplyProblem = 'offline' | 'closed' | 'busy';

/** The fields of the form as the browser would send them, without the file inputs left empty. */
function fields(form: HTMLFormElement): Payload {
    return Object.fromEntries(
        [...new FormData(form)].filter(
            ([, value]) =>
                !(
                    value instanceof File &&
                    value.name === '' &&
                    value.size === 0
                ),
        ),
    );
}

function problemOf(status: number): ApplyProblem {
    if (status === 404 || status === 410) {
        return 'closed';
    }

    return status === 429 ? 'busy' : 'offline';
}

/**
 * Sends the application form of a vacancy as it is, files included, and keeps nothing: what the person wrote stays in the
 * form itself, so a failed send loses nothing and «Reintentar» sends the same form again.
 */
export function useCareersApply(url: string) {
    const http = useHttp<Payload, unknown>({});
    const [received, setReceived] = useState(false);
    const [problem, setProblem] = useState<ApplyProblem | undefined>(undefined);
    const [sent, setSent] = useState<HTMLFormElement | null>(null);

    const send = (form: HTMLFormElement) => {
        setSent(form);
        setProblem(undefined);
        http.transform(() => fields(form));
        http.post(url, {
            onSuccess: () => setReceived(true),
            onHttpException: (response) =>
                setProblem(problemOf(response.status)),
            onNetworkError: () => setProblem('offline'),
        }).catch(() => undefined);
    };

    const errors: ApplyErrors = http.errors;

    return {
        received,
        problem,
        errors,
        processing: http.processing,
        send,
        retry: () => {
            if (sent !== null) {
                send(sent);
            }
        },
    };
}
