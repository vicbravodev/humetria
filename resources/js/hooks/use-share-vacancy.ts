import { useState } from 'react';
import { copyLink, shareVacancy } from '@/lib/recruitment/share';
import type { ShareResult } from '@/lib/recruitment/share';

/** Sharing a vacancy from its page, and what the button says after: «Enlace copiado» for a moment. */
export function useShareVacancy(title: string, url: string) {
    const [result, setResult] = useState<ShareResult | null>(null);
    const done = (next: ShareResult) => {
        setResult(next);
        window.setTimeout(() => setResult(null), 2500);
    };

    return {
        result,
        share: () => void shareVacancy(navigator, { title, url }).then(done),
        copy: () => void copyLink(navigator, url).then(done),
    };
}
