import { useEffect, useRef } from 'react';

/**
 * Brings the line just added into view with its first field in focus: the field of the last line, by the id `fieldId`
 * gives for its index, focused without jumping, then its row scrolled to the nearest edge. The row's own scroll margin
 * keeps it clear of a sticky foot («Enviar solicitud» on the phone), behind which a list could not open. Returns what to
 * call when a line is added; a line taken out moves nothing.
 */
export function useRevealAddedLine(
    count: number,
    fieldId: (index: number) => string,
): () => void {
    const added = useRef(false);

    useEffect(() => {
        if (!added.current) {
            return;
        }

        added.current = false;
        const field = document.getElementById(fieldId(count - 1));
        field?.focus({ preventScroll: true });
        field?.closest('li')?.scrollIntoView({ block: 'nearest' });
    }, [count, fieldId]);

    return () => {
        added.current = true;
    };
}
