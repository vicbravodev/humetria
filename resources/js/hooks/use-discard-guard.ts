import type { FormComponentRef } from '@inertiajs/core';
import { useRef, useState } from 'react';
import { formSnapshot } from '@/lib/form-snapshot';

/**
 * Closing a form with changes asks first (decisiones.md, «Acabado fino y movimiento»). The panel or dialog opens through
 * `requestOpenChange`: Escape, a click outside, the X and «Cancelar» close it at once when what the form would send is
 * what it opened with (`remember`, when it opens), and otherwise ask (`asking`) until the person discards or goes on.
 * The server accepting the form closes it through the caller's `onOpenChange`, without asking.
 */
export function useDiscardGuard(onOpenChange: (open: boolean) => void) {
    const form = useRef<FormComponentRef>(null);
    const opened = useRef<string | null>(null);
    const [asking, setAsking] = useState(false);
    const current = () =>
        form.current === null ? null : formSnapshot(form.current.getFormData());

    return {
        form,
        asking,
        setAsking,
        remember: () => {
            opened.current = current();
        },
        requestOpenChange: (open: boolean) => {
            if (
                !open &&
                opened.current !== null &&
                current() !== opened.current
            ) {
                setAsking(true);

                return;
            }

            onOpenChange(open);
        },
        discard: () => {
            setAsking(false);
            onOpenChange(false);
        },
    };
}
