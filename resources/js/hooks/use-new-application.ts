import { router } from '@inertiajs/react';
import { useState } from 'react';
import { useAudienceCount } from '@/hooks/use-audience-count';
import {
    applicationPayload,
    audienceProblem,
    initialApplication,
} from '@/lib/surveys/new-application';
import type { NewApplicationState } from '@/lib/surveys/new-application';
import { store } from '@/routes/tenant/surveys/applications';

/**
 * The form of a new application while it is filled in, and its send: as a draft or launched at once. Nothing goes to the
 * server until one of its buttons is pressed.
 */
export function useNewApplication(
    tenantSlug: string,
    surveyId: string,
    today: string,
) {
    const [state, setState] = useState(() => initialApplication(today));
    const [errors, setErrors] = useState<Partial<Record<string, string>>>({});
    const [processing, setProcessing] = useState(false);
    const people = useAudienceCount(tenantSlug, surveyId, state);

    const change = (next: Partial<NewApplicationState>) =>
        setState((current) => ({ ...current, ...next }));

    const send = (launch: boolean) => {
        const audience = audienceProblem(state);

        if (audience !== null) {
            setErrors({ audience });

            return;
        }

        router.post(
            store.url([tenantSlug, surveyId]),
            applicationPayload(state, launch),
            {
                preserveScroll: true,
                onStart: () => setProcessing(true),
                onFinish: () => setProcessing(false),
                onSuccess: () => setErrors({}),
                onError: setErrors,
            },
        );
    };

    return {
        state,
        errors,
        processing,
        people,
        /** How many the launch invites: the whole company, or the centers and areas chosen; null while unknown. */
        invites: state.everyone ? people.everyone : people.some,
        change,
        value: (key: string, value: string) =>
            change({ values: { ...state.values, [key]: value } }),
        saveDraft: () => send(false),
        launch: () => send(true),
    };
}

export type NewApplicationForm = ReturnType<typeof useNewApplication>;
