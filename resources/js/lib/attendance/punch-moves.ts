import { firstStepNotice, stepThatProceeds } from '@/lib/attendance/next-step';
import type { MarkType } from '@/lib/attendance/next-step';
import { punchMessage } from '@/lib/attendance/punch';
import type { Agreement } from '@/lib/attendance/punch-agreement';
import type { PunchState } from '@/lib/attendance/punch-state';

/** What Marcar does between marks, given its state: the agreement signed apart, and «Intentar de nuevo». */

/** The screen of a browser that knows nobody. */
export const NOBODY: PunchState = { person: null, marks: null, feedback: null };

const AGREEMENT_SIGNED =
    'Listo: su firma del acuerdo quedó registrada en su acta. Ya puede marcar.';

const AGREEMENT_FORGOTTEN =
    'Pasó demasiado tiempo. Vuelva a marcar para firmar el acuerdo.';

/** How signing the agreement apart went, as Marcar shows it after: signed, a newer version to read, or nobody remembered here. */
export function agreementMoves(
    state: PunchState,
    setState: (state: PunchState) => void,
) {
    return {
        /** The agreement is signed: back to the screen before marking, saying so. */
        agreementSigned: () =>
            setState({
                ...state,
                feedback: { kind: 'done', text: AGREEMENT_SIGNED },
            }),
        /** The version read is no longer the current one: the new one to read. */
        agreementOutdated: (agreement: Agreement) =>
            setState({
                ...state,
                feedback: {
                    kind: 'error',
                    text: punchMessage('agreement_not_accepted'),
                    reason: 'agreement_not_accepted',
                    agreement,
                },
            }),
        /** The browser no longer remembers who marked here: back to Marcar, to mark (and be asked the agreement) again. */
        agreementForgotten: () =>
            setState({
                ...NOBODY,
                feedback: { kind: 'error', text: AGREEMENT_FORGOTTEN },
            }),
    };
}

/**
 * «Intentar de nuevo»: marks again what was tried, with what `extraFor` gives it to carry (the reason of a return), unless the
 * server already said it does not proceed (it says which goes first).
 */
export function retryMark<Extra>(
    {
        state,
        setState,
        extraFor,
    }: {
        state: PunchState;
        setState: (state: PunchState) => void;
        extraFor?: ((type: MarkType) => Extra) | undefined;
    },
    tapped: MarkType,
    mark: (type: MarkType, extra?: Extra) => Promise<void>,
) {
    const next = state.person?.next ?? [];

    if (stepThatProceeds(tapped, next) === tapped) {
        void mark(tapped, extraFor?.(tapped));

        return;
    }

    setState({
        ...state,
        feedback: { kind: 'error', text: firstStepNotice(next) },
    });
}
