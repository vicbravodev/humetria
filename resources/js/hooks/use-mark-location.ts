import { useEffect, useState } from 'react';
import { markPoint, type MarkPoint } from '@/lib/attendance/mark-location';

type Located = { url: string; point: MarkPoint | null };

/**
 * The point of a mark, asked to the server only while `url` is given (the map is open): each ask goes to the audit trail,
 * so it is never asked ahead. `undefined` while it is on its way; null when it could not be read.
 */
export function useMarkLocation(
    url: string | null,
): MarkPoint | null | undefined {
    const [located, setLocated] = useState<Located | null>(null);

    useEffect(() => {
        if (url === null) {
            return;
        }

        const controller = new AbortController();

        void fetch(url, {
            signal: controller.signal,
            headers: { Accept: 'application/json' },
        })
            .then(async (response) =>
                response.ok ? markPoint(await response.json()) : null,
            )
            .catch(() => null)
            .then((point) => {
                if (!controller.signal.aborted) {
                    setLocated({ url, point });
                }
            });

        return () => controller.abort();
    }, [url]);

    return located === null || located.url !== url ? undefined : located.point;
}
