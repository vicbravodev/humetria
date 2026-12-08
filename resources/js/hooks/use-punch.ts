import { router } from '@inertiajs/react';
import { useRef, useState } from 'react';
import { keepAnswer } from '@/hooks/use-offline-store';
import { forgetPushHere, rememberMarkHere } from '@/hooks/use-push-offer';
import { refreshPerson, useFreshPerson } from '@/hooks/use-fresh-person';
import { xsrfToken } from '@/lib/assistant/xsrf';
import { currentPosition } from '@/lib/attendance/geolocation';
import type { LocationError } from '@/lib/attendance/geolocation';
import { firstStepNotice, stepThatProceeds } from '@/lib/attendance/next-step';
import type { MarkType } from '@/lib/attendance/next-step';
import { dayMarks, punch, punchMessage } from '@/lib/attendance/punch';
import type { PunchPhase } from '@/lib/attendance/punch-phase';
import type { PunchDeps, PunchMode, Signer } from '@/lib/attendance/punch';
import {
    asksAgain,
    initialState,
    stateAfter,
    unsupportedState,
    withPagePerson,
} from '@/lib/attendance/punch-state';
import type { PunchState } from '@/lib/attendance/punch-state';
import type { Agreement } from '@/lib/attendance/punch-agreement';
import { PUNCH_TIMEOUTS } from '@/lib/attendance/signed-request';
import { workerSlug } from '@/lib/pwa/sw-rules';
import type { SignedKey } from '@/lib/webauthn';

/** What a mark may carry besides its type: the code the camera just read for it, and why the person came back (a return). */
export type MarkExtra = { scanned?: string; reason?: string | undefined };

/** `navigator.credentials.get()` for a signature; null when the browser gave something else. */
export async function getKey(
    options: PublicKeyCredentialRequestOptions,
): Promise<SignedKey | null> {
    const credential = await navigator.credentials.get({ publicKey: options });

    return credential instanceof PublicKeyCredential &&
        credential.response instanceof AuthenticatorAssertionResponse
        ? {
              rawId: credential.rawId,
              type: credential.type,
              response: credential.response,
          }
        : null;
}

const NOBODY: PunchState = { person: null, marks: null, feedback: null };

const AGREEMENT_SIGNED =
    'Listo: su firma del acuerdo quedó registrada en su acta. Ya puede marcar.';

const AGREEMENT_FORGOTTEN =
    'Pasó demasiado tiempo. Vuelva a marcar para firmar el acuerdo.';

/** The position now, or why there is none; none asked of a remote person, whose position the server drops. */
async function locate(ask: boolean) {
    if (!ask) {
        return { position: null, error: null };
    }

    const located = await currentPosition(
        'geolocation' in navigator ? navigator.geolocation : undefined,
    );

    return located.ok
        ? { position: located.position, error: null }
        : { position: null, error: located.error };
}

/**
 * What marking is signed and sent with: the browser's fetch, the device's key (saying which test it is on) and the CSRF token;
 * what the answer carries for the phone's queue (tickets, context) is kept. When the company marks without a connection the
 * requests have a time limit: 4 s for the server's challenge and 20 s for the mark, after which it goes to the queue.
 */
function punchDeps(
    setPhase: (phase: PunchPhase | null) => void,
    offline: boolean,
): PunchDeps {
    return {
        fetcher: fetch.bind(window),
        getKey: async (options) => {
            setPhase('signing');
            const key = await getKey(options);
            setPhase('verifying');

            return key;
        },
        xsrf: xsrfToken(document.cookie),
        onAnswer: keepAnswer,
        ...(offline ? { timeouts: PUNCH_TIMEOUTS } : {}),
    };
}

/**
 * «¿No es usted?»: this phone gives the notices of the person up first (best effort), then the browser forgets them. The company
 * is the one in the address.
 */
async function forgetHere(
    forgetUrl: string,
    onForgotten: () => void,
): Promise<void> {
    const slug = workerSlug(window.location.pathname);

    if (slug !== null) {
        await forgetPushHere(slug);
    }

    router.post(
        forgetUrl,
        {},
        { preserveScroll: true, onSuccess: onForgotten },
    );
}

/** How signing the agreement apart went, as Marcar shows it after: signed, a newer version to read, or nobody remembered here. */
function agreementMoves(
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

/** «Intentar de nuevo»: marks again what was tried, unless the server already said it does not proceed (it says which goes first). */
function retryMark(
    {
        state,
        setState,
    }: { state: PunchState; setState: (state: PunchState) => void },
    tapped: MarkType,
    mark: (type: MarkType) => Promise<void>,
) {
    const next = state.person?.next ?? [];

    if (stepThatProceeds(tapped, next) === tapped) {
        void mark(tapped);

        return;
    }

    setState({
        ...state,
        feedback: { kind: 'error', text: firstStepNotice(next) },
    });
}

/**
 * Marks from this device. The position is asked at every tap (whoever taps may not be who the screen shows) and kept
 * nowhere, except for a remote person, whose position the server drops: theirs is not asked, unless a mark is refused
 * for lack of one (someone else tapped). After each mark the screen shows only what the server said of the person it
 * verified. While it works it says which test it is on (position, the person's fingerprint, face or PIN, the server's
 * check). The agreement is signed apart (`agreementSigned`, `agreementOutdated`, `agreementForgotten` say how it went); `retry` marks again
 * what was tried, but never spends a signature on a step that the server already said does not proceed; `dismiss` closes
 * the answer. «¿No es usted?» makes the browser forget the person. A code read with the app's own camera wins over the
 * one the page opened with (the screen's QR, scanned outside); a second tap before the screen changes sends no second
 * mark. With `onOffline`, a mark that got no answer (no network, or too slow) goes to the phone's queue instead of failing.
 */
export function usePunch({
    optionsUrl,
    punchUrl,
    forgetUrl,
    qr,
    initial,
    initialMarks,
    initialAgreement = null,
    mode,
    onOffline = null,
}: {
    optionsUrl: string;
    punchUrl: string;
    forgetUrl: string;
    qr: string | null;
    initial: Signer | null;
    /** The marks of the day of the person of the session, as the page sends them; none for anyone else. */
    initialMarks?: unknown[] | undefined;
    /** The agreement the page asks the person of the session to sign before marking. */
    initialAgreement?: Agreement | null;
    mode: PunchMode;
    /** What to do with a mark that could not reach the server, with the code read for it; null: it fails. */
    onOffline?: ((type: MarkType, code: string | null) => void) | null;
}) {
    const [state, setState] = useState<PunchState>(
        initialState(initial, dayMarks(initialMarks), initialAgreement),
    );
    useFreshPerson(initial, (person) =>
        setState(withPagePerson(state, person, dayMarks(initialMarks))),
    );
    const [phase, setPhase] = useState<PunchPhase | null>(null);
    const [location, setLocation] = useState<LocationError | null>(null);
    const [asksPosition, setAsksPosition] = useState(mode !== 'remote');
    const [tapped, setTapped] = useState<MarkType>('start');
    const [read, setRead] = useState<string | null>(null);
    const marking = useRef(false);
    const code = read ?? qr;

    const attempt = async (type: MarkType, extra: MarkExtra) => {
        const { scanned, reason } = extra;
        setPhase('locating');
        setState({ ...state, feedback: null });
        const located = await locate(asksPosition);
        setLocation(located.error);
        const outcome = await punch(
            {
                optionsUrl,
                punchUrl,
                type,
                qr: scanned ?? code,
                position: located.position,
                returnReason: reason,
            },
            punchDeps(setPhase, onOffline !== null),
        );
        setPhase(null);

        if (
            outcome.kind === 'failed' &&
            outcome.reason === 'offline' &&
            onOffline !== null
        ) {
            onOffline(type, scanned ?? code);

            return;
        }

        setAsksPosition(asksAgain(asksPosition, outcome));
        setState(stateAfter(outcome));

        // An answer that names the person: the page's day of them, for the step (spec 4).
        if (outcome.kind === 'done' || outcome.person !== null) {
            void refreshPerson();
        }

        if (outcome.kind === 'done') {
            // The first accepted mark is when the start may offer the notices.
            rememberMarkHere();
        }
    };

    const mark = async (type: MarkType, extra: MarkExtra = {}) => {
        if (marking.current) {
            return;
        }

        setTapped(type);

        if (!('PublicKeyCredential' in window)) {
            setState(unsupportedState(state));

            return;
        }

        marking.current = true;

        try {
            await attempt(type, extra);
        } finally {
            marking.current = false;
        }
    };

    return {
        ...state,
        phase,
        location,
        /** The code the next mark carries: the one read in the app, or the one the page opened with. */
        code,
        /** The code was read inside the app. */
        readInApp: read !== null,
        /** Keeps the code the app's camera read for the marks that follow. */
        readCode: setRead,
        mark,
        ...agreementMoves(state, setState),
        forget: () => forgetHere(forgetUrl, () => setState(NOBODY)),
        retry: () => retryMark({ state, setState }, tapped, mark),
        dismiss: () => setState({ ...state, feedback: null }),
    };
}
