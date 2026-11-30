import { router } from '@inertiajs/react';
import type { Page } from '@inertiajs/core';
import { useState } from 'react';
import { toast } from 'sonner';

/**
 * A press of an AI button of Reclutamiento: one POST that keeps the page as it is (what RH was writing stays) and hands
 * back the page with what the AI proposed. A refusal («La IA está apagada», a CV without text…) comes back on `ai` and is
 * said in a toast; nothing is ever saved by the AI on its own.
 */
export function useAiRequest() {
    const [busy, setBusy] = useState(false);

    const run = (url: string, onDone: (page: Page) => void = () => {}) => {
        router.post(
            url,
            {},
            {
                preserveScroll: true,
                preserveState: true,
                onStart: () => setBusy(true),
                onFinish: () => setBusy(false),
                onSuccess: onDone,
                onError: (errors) =>
                    toast.error(
                        errors['ai'] ??
                            'La IA no respondió. Intenta de nuevo en unos minutos.',
                    ),
            },
        );
    };

    return { busy, run };
}
