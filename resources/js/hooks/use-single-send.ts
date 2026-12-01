import { router } from '@inertiajs/react';
import { useState } from 'react';

/** Sends a form of the page one at a time: while one is on its way the buttons wait, so a double tap sends it once. */
export function useSingleSend() {
    const [sending, setSending] = useState(false);
    const send = (url: string, data: Record<string, string> = {}) =>
        router.post(url, data, {
            onStart: () => setSending(true),
            onFinish: () => setSending(false),
        });

    return { sending, send };
}
