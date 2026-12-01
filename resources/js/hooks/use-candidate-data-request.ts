import { router, useHttp } from '@inertiajs/react';

/** The kinds of request that take the person's words: what to correct, or the use they oppose. */
export type WordedRequestKind = 'rectification' | 'opposition';

/**
 * Files a correction or an opposition from the personal link with what the person wrote. These pages keep no session, so
 * it goes in the background and a refusal comes back as JSON; once filed, the page reloads to show it on its way.
 */
export function useCandidateDataRequest(
    url: string,
    kind: WordedRequestKind,
    onFiled: () => void,
) {
    const http = useHttp<{ type: WordedRequestKind; details: string }, unknown>(
        { type: kind, details: '' },
    );

    const send = () => {
        http.post(url, {
            onSuccess: () => {
                onFiled();
                router.reload();
            },
        }).catch(() => undefined);
    };

    return {
        details: http.data.details,
        setDetails: (details: string) => http.setData('details', details),
        error: http.errors.details,
        processing: http.processing,
        send,
    };
}
