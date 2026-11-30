import { useEffect, useState } from 'react';

/** The text of a file, or null when it could not be read. */
async function read(url: string, signal: AbortSignal): Promise<string | null> {
    try {
        const response = await fetch(url, { signal });

        return response.ok ? await response.text() : null;
    } catch {
        return null;
    }
}

/**
 * The XML of a receipt as text, read once it is asked for (`url` is null until then), to show it as text and never as a
 * document. Undefined while it is read; null when it could not be.
 */
export function useReceiptText(url: string | null): string | null | undefined {
    const [answered, setRead] = useState<{
        url: string;
        text: string | null;
    } | null>(null);

    useEffect(() => {
        if (url === null) {
            return;
        }

        const controller = new AbortController();

        void read(url, controller.signal).then((text) => {
            if (!controller.signal.aborted) {
                setRead({ url, text });
            }
        });

        return () => controller.abort();
    }, [url]);

    return answered !== null && answered.url === url
        ? answered.text
        : undefined;
}
