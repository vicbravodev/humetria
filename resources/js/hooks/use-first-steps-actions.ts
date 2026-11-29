import { router, usePage } from '@inertiajs/react';
import { toast } from 'sonner';
import { revertWithNotice } from '@/lib/optimistic';
import { hide, welcome } from '@/routes/tenant/first-steps';

/**
 * What the owner can do with the first steps: mark the welcome as seen, or hide them. Whoever works as the owner changes
 * nothing of theirs: `hide` is then undefined and `seen` does nothing.
 */
export function useFirstStepsActions(): {
    welcomePending: boolean;
    seen: () => void;
    hide: (() => void) | undefined;
} {
    const { tenant, impersonator, firstSteps } = usePage().props;
    const slug = tenant?.slug;
    const mine = impersonator === null && slug !== undefined;

    return {
        // The welcome is for the owner who has not seen it, never for a superadmin working as them.
        welcomePending:
            impersonator === null &&
            firstSteps?.welcomed === false &&
            firstSteps.hidden === false,
        seen: () => {
            if (mine) {
                router.post(
                    welcome.url(slug),
                    {},
                    {
                        preserveScroll: true,
                        preserveState: true,
                        // The welcome closes at once and the request runs aside (an optimistic visit is async). Waiting for
                        // it, the dialog stayed open over the panel: a step opened meanwhile was cut short by the request,
                        // and closing the dialog sent a second one that cut short the step's visit.
                        optimistic: (props) => ({
                            firstSteps:
                                props.firstSteps === null
                                    ? null
                                    : { ...props.firstSteps, welcomed: true },
                        }),
                    },
                );
            }
        },
        // Hidden at once; a refusal puts the steps back and says so (lib/optimistic.ts).
        hide: mine
            ? () =>
                  router.post(
                      hide.url(slug),
                      {},
                      {
                          preserveScroll: true,
                          optimistic: (props) => ({
                              firstSteps:
                                  props.firstSteps === null
                                      ? null
                                      : { ...props.firstSteps, hidden: true },
                          }),
                          ...revertWithNotice(toast.error),
                      },
                  )
            : undefined,
    };
}
