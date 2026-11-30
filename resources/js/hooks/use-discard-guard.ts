import type { FormComponentRef } from '@inertiajs/core';
import { useRef, useState } from 'react';
import { formSnapshot } from '@/lib/form-snapshot';

/**
 * Closing a form with changes asks first (decisiones.md, «Acabado fino y movimiento»). The panel or dialog opens through
 * `requestOpenChange`: Escape, a click outside, the X and «Cancelar» close it at once when what the form would send is
 * what it opened with (`remember`, when it opens), and otherwise ask (`asking`) until the person discards or goes on.
 * The server accepting the form closes it through the caller's `onOpenChange`, without asking. A piece that does not hold
 * the form itself (BottomSheet) passes `read`, what its form would send now, or null without one.
 * `requestOpenChange` says whether it went through: false while it asks, and false when it closes the question instead.
 */
export function useDiscardGuard(
    onOpenChange: (open: boolean) => void,
    read?: () => string | null,
) {
    const form = useRef<FormComponentRef>(null);
    const opened = useRef<string | null>(null);
    const [asking, setAsking] = useState(false);
    const current =
        read ??
        (() =>
            form.current === null
                ? null
                : formSnapshot(form.current.getFormData()));

    return {
        form,
        asking,
        setAsking,
        remember: () => {
            opened.current = current();
        },
        requestOpenChange: (open: boolean): boolean => {
            // The question takes the focus a render before it listens to Escape, and meanwhile the form hears it:
            // that Escape answers the question as «Seguir editando» does, instead of asking again and being lost.
            if (!open && asking) {
                setAsking(false);

                return false;
            }

            if (
                !open &&
                opened.current !== null &&
                current() !== opened.current
            ) {
                setAsking(true);

                return false;
            }

            onOpenChange(open);

            return true;
        },
        discard: () => {
            setAsking(false);
            onOpenChange(false);
        },
    };
}
