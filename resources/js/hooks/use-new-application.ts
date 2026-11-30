import { router } from '@inertiajs/react';
import { useState } from 'react';
import { useAudienceCount } from '@/hooks/use-audience-count';
import {
    applicationPayload,
    audienceProblem,
    draftApplication,
    initialApplication,
} from '@/lib/surveys/new-application';
import type {
    ApplicationDraft,
    NewApplicationState,
} from '@/lib/surveys/new-application';
import { store, update } from '@/routes/tenant/surveys/applications';

/**
 * The form of a new application while it is filled in, and its send: as a draft or launched at once. Nothing goes to the
 * server until one of its buttons is pressed.
 */
export function useNewApplication(
    tenantSlug: string,
    surveyId: string,
    opening: { today: string; draft: ApplicationDraft | null },
) {
    const { today, draft } = opening;
    const [state, setState] = useState(() =>
        draft === null ? initialApplication(today) : draftApplication(draft),
    );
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

        const payload = applicationPayload(state, launch);
        const sending = {
            preserveScroll: true,
            onStart: () => setProcessing(true),
            onFinish: () => setProcessing(false),
            onSuccess: () => setErrors({}),
            onError: setErrors,
        };

        if (draft === null) {
            router.post(store.url([tenantSlug, surveyId]), payload, sending);
        } else {
            router.put(
                update.url([tenantSlug, surveyId, draft.id]),
                payload,
                sending,
            );
        }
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
