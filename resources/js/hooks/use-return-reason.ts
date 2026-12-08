import { useState } from 'react';
import type { PunchFeedback } from '@/lib/attendance/punch-state';
import { asksReturnReason } from '@/lib/attendance/return-reason';

/**
 * The form of «Regresé a trabajar» (spec 5): open when the person taps it, or when the server refused a start that is a return
 * because it came without its reason. What is written outlives the form while the mark is sent and checked, so a refusal for
 * something else (the code, the position) and the mark again carry it still; it is forgotten once a mark is taken, or when the
 * person cancels.
 */
export function useReturnReason(feedback: PunchFeedback | null) {
    const [asking, setAsking] = useState(false);
    const [text, setText] = useState('');

    // A mark taken: the reason went with it (or was not asked), and a later return asks again.
    if (!asking && feedback?.kind === 'done' && text !== '') {
        setText('');
    }

    return {
        open: asking || asksReturnReason(feedback),
        text,
        setText,
        /** «Regresé a trabajar»: the form opens, with what was written so far. */
        ask: () => setAsking(true),
        /** «Marcar mi regreso»: the form closes and the mark carries what was written. */
        sent: () => setAsking(false),
        /** «Cancelar»: the form closes and what was written is forgotten. */
        cancelled: () => {
            setAsking(false);
            setText('');
        },
    };
}

export type ReturnReasonForm = ReturnType<typeof useReturnReason>;
