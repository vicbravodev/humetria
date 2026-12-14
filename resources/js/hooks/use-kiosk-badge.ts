import { useRef, useState } from 'react';
import { useKioskSession } from '@/hooks/use-kiosk-session';
import type { Which } from '@/lib/attendance/kiosk-badge';
import { tabletWhere } from '@/lib/attendance/kiosk-position';
import type { KioskView } from '@/lib/attendance/kiosk-steps';

const REST: KioskView = { step: 'rest' };

/**
 * The center's tablet with a badge and a PIN (criterio 5.5): its steps, from the QR at rest to the person's week. What it holds
 * of the person lives in memory only, and `rest` forgets it all at once (useKioskSession). One request at a time: each ticket
 * serves once.
 */
export function useKioskBadge(base: string) {
    const [view, setView] = useState<KioskView>(REST);
    const [busy, setBusy] = useState(false);
    const [reason, setReason] = useState('');
    const session = useKioskSession(base, setView, setBusy);
    const { step, hold } = session;
    // A second tap while the tablet reads where it is does nothing: it would spend the same ticket twice.
    const locating = useRef(false);

    const pin = (value: string) => {
        if (view.step !== 'pin') {
            return;
        }

        if (view.purpose === 'choose') {
            hold({ chosen: value });
            setView({ step: 'pin', purpose: 'repeat' });
        } else if (view.purpose === 'repeat' && value !== session.chosen()) {
            setView({ step: 'problem', reason: 'mismatch' });
        } else {
            void session.identify(
                view.purpose === 'repeat' ? 'first' : 'identify',
                value,
            );
        }
    };

    return {
        view,
        busy,
        reason,
        setReason,
        pin,
        rest: () => {
            session.forget();
            setReason('');
            setView(REST);
        },
        start: () => setView({ step: 'badge', again: false }),
        badge: (code: string) => {
            hold({ badge: code });
            setView({ step: 'pin', purpose: 'identify' });
        },
        firstTime: () => setView({ step: 'pin', purpose: 'choose' }),
        /** After a problem: the PIN again with the same badge, or choosing it again after two that differed. */
        retry: () =>
            setView({
                step: 'pin',
                purpose:
                    view.step === 'problem' && view.reason === 'mismatch'
                        ? 'choose'
                        : 'identify',
            }),
        person: session.person,
        /** The mark, with where the tablet is: the server takes none without it (criterio 3.4). */
        mark: (type: string) => {
            if (locating.current) {
                return;
            }

            locating.current = true;
            setBusy(true);
            hold({ type });
            void tabletWhere(
                'geolocation' in navigator ? navigator.geolocation : undefined,
            )
                .then((where) => step('mark', { type, ...where }))
                .finally(() => {
                    locating.current = false;
                    setBusy(false);
                });
        },
        week: (which: Which) => void step('week', { which }),
        confirm: (which: Which, digest: string) =>
            void step('week/confirm', { which, digest }),
        dispute: (which: Which, digest: string) =>
            void step('week/dispute', { which, digest, reason }),
        greet: () => setView({ step: 'greeting', refusal: null }),
    };
}

export type KioskBadge = ReturnType<typeof useKioskBadge>;
