import { useEffect, useState } from 'react';
import { peopleIn } from '@/lib/surveys/new-application';
import type { NewApplicationState } from '@/lib/surveys/new-application';
import { audience } from '@/routes/tenant/surveys';

// ponytail: each count loads every active person of the audience on the server only to count them (ApplicationAudience::people); fine for hundreds, a count-only query on Roster is the upgrade when companies reach thousands.
function useCount(url: string | null): number | null {
    const [count, setCount] = useState<{
        url: string;
        people: number | null;
    }>();

    useEffect(() => {
        if (url === null) {
            return;
        }
        const controller = new AbortController();

        fetch(url, {
            headers: { Accept: 'application/json' },
            signal: controller.signal,
        })
            .then((response) => (response.ok ? response.json() : null))
            .then((body: unknown) => setCount({ url, people: peopleIn(body) }))
            .catch(() => undefined);

        return () => controller.abort();
    }, [url]);

    return count !== undefined && count.url === url ? count.people : null;
}

/**
 * How many active people a roster reaches: the whole company, and the centers and areas chosen. Counts only, asked of
 * the server while the roster is chosen; null until it answers.
 */
export function useAudienceCount(
    tenantSlug: string,
    surveyId: string,
    state: NewApplicationState,
) {
    const roster = state.entry === 'roster';
    const chosen = state.centers.length > 0 || state.areas.length > 0;
    const everyone = useCount(
        roster ? audience.url([tenantSlug, surveyId]) : null,
    );
    const some = useCount(
        roster && chosen
            ? audience.url([tenantSlug, surveyId], {
                  query: {
                      work_center_ids: state.centers.map(({ value }) => value),
                      area_ids: state.areas.map(({ value }) => value),
                  },
              })
            : null,
    );

    return { everyone, some: chosen ? some : null };
}
