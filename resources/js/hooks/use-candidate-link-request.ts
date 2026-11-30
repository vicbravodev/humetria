import { useHttp } from '@inertiajs/react';
import { useState } from 'react';

/** What became of asking for a new link: sent (the same answer whether the email is anyone's), too many tries, no connection. */
export type LinkRequestOutcome = 'sent' | 'busy' | 'offline';

/** Asks for a new personal link to the email the person typed; nothing is kept but the outcome. */
export function useCandidateLinkRequest(url: string) {
    const http = useHttp<{ email: string }, unknown>({ email: '' });
    const [outcome, setOutcome] = useState<LinkRequestOutcome | undefined>(
        undefined,
    );

    const send = () => {
        setOutcome(undefined);
        http.post(url, {
            onSuccess: () => setOutcome('sent'),
            onHttpException: (response) =>
                setOutcome(response.status === 429 ? 'busy' : 'offline'),
            onNetworkError: () => setOutcome('offline'),
        }).catch(() => undefined);
    };

    return {
        email: http.data.email,
        setEmail: (email: string) => http.setData('email', email),
        error: http.errors.email,
        processing: http.processing,
        outcome,
        send,
    };
}
