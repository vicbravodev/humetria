import { useEffect, useState } from 'react';
import { parseTextsPage, textsPageUrl } from '@/lib/surveys/results-texts';
import type { TextsPage } from '@/lib/surveys/results-texts';

/** One page of texts, or null when it could not be read. */
async function ask(
    url: string,
    signal: AbortSignal,
): Promise<TextsPage | null> {
    try {
        const response = await fetch(url, {
            signal,
            headers: { Accept: 'application/json' },
        });

        return response.ok ? parseTextsPage(await response.json()) : null;
    } catch {
        return null;
    }
}

/**
 * The texts of an open question, read from the server a page at a time. Until a page arrives, `texts` is undefined; when
 * it could not be read, null. An answer for another page is never shown.
 */
export function useSurveyTexts(url: string, question: string) {
    const [page, setPage] = useState(1);
    const asked = textsPageUrl(url, question, page);
    const [answered, setAnswered] = useState<{
        url: string;
        texts: TextsPage | null;
    } | null>(null);

    useEffect(() => {
        const controller = new AbortController();

        void ask(asked, controller.signal).then((texts) => {
            if (!controller.signal.aborted) {
                setAnswered({ url: asked, texts });
            }
        });

        return () => controller.abort();
    }, [asked]);

    return {
        texts:
            answered !== null && answered.url === asked
                ? answered.texts
                : undefined,
        page,
        setPage,
    };
}
