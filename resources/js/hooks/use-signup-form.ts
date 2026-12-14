import { useHttp } from '@inertiajs/react';
import { useState } from 'react';
import type { SignupProblem } from '@/lib/organization/signup-form';
import { problemOf } from '@/lib/organization/signup-form';

type Payload = Record<string, FormDataEntryValue>;

/** The fields an error can be on. */
export type SignupErrors = Partial<
    Record<
        | 'ticket'
        | 'keyword'
        | 'name'
        | 'mobile'
        | 'email'
        | 'gender'
        | 'job_title'
        | 'notice',
        string
    >
>;

/**
 * Sends the signup form of a work center as it is and keeps nothing: what the person wrote stays in the form itself, so a
 * failed send loses nothing and «Reintentar» sends the same form again. Once it arrives, `sent` holds the contact the
 * invitation will go to.
 */
export function useSignupForm(url: string) {
    const http = useHttp<Payload, unknown>({});
    const [sent, setSent] = useState<Payload | undefined>(undefined);
    const [problem, setProblem] = useState<SignupProblem | undefined>(
        undefined,
    );
    const [form, setForm] = useState<HTMLFormElement | null>(null);

    const send = (element: HTMLFormElement) => {
        const fields = Object.fromEntries(new FormData(element));

        setForm(element);
        setProblem(undefined);
        http.transform(() => fields);
        http.post(url, {
            onSuccess: () => setSent(fields),
            onHttpException: (response) =>
                setProblem(problemOf(response.status)),
            onNetworkError: () => setProblem('offline'),
        }).catch(() => undefined);
    };

    const errors: SignupErrors = http.errors;

    return {
        sent,
        problem,
        errors,
        processing: http.processing,
        send,
        retry: () => {
            if (form !== null) {
                send(form);
            }
        },
    };
}
