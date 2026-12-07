import { useRef, useState } from 'react';
import { kioskPost } from '@/lib/attendance/kiosk-badge';
import type { KioskAnswer } from '@/lib/attendance/kiosk-badge';
import type { StrokeInput } from '@/lib/signature-stroke';
import {
    afterAnswer,
    documentOf,
    listedOf,
    signedOf,
    TABLET_NOTICES,
    TABLET_START,
    ticketOf,
} from '@/lib/signatures/tablet';
import type { TabletRow, TabletView } from '@/lib/signatures/tablet';
import type { TabletProps } from '@/types';

type Memory = {
    badge: string;
    ticket: string | null;
    stroke: StrokeInput | null;
};

const BLANK: Memory = { badge: '', ticket: null, stroke: null };

/**
 * The requests of the tablet, one at a time: each carries the ticket of the last answer and keeps the one it hands out. `forget`
 * drops the badge, the ticket and the stroke, and every answer still on its way.
 */
function useTabletMemory() {
    const memory = useRef<Memory>({ ...BLANK });
    const round = useRef(0);
    const [busy, setBusy] = useState(false);

    const send = async (
        url: string,
        body: Record<string, unknown>,
    ): Promise<KioskAnswer | null> => {
        const mine = round.current;
        setBusy(true);
        const ticket = memory.current.ticket;
        const answer = await kioskPost(url, { ...body, ticket });

        if (mine !== round.current) {
            return null;
        }

        setBusy(false);
        memory.current.ticket =
            answer.kind === 'ok' || answer.kind === 'refused'
                ? ticketOf(answer.body)
                : null;

        if (answer.kind === 'expired') {
            window.location.reload();

            return null;
        }

        return answer;
    };

    const forget = () => {
        round.current += 1;
        memory.current = { ...BLANK };
        setBusy(false);
    };

    return {
        busy,
        send,
        forget,
        /** The badge typed and the stroke drawn, until the screen rests. */
        held: (): Memory => memory.current,
        hold: (patch: Partial<Pick<Memory, 'badge' | 'stroke'>>) => {
            memory.current = { ...memory.current, ...patch };
        },
    };
}

/**
 * «Documentos por firmar» on the center's tablet, step by step: the badge, the PIN, the list, a document read and traced, the PIN
 * again. What it holds of the person (the badge typed, the ticket, the stroke, their name and documents) lives in memory only,
 * never in the address nor the history, and `rest` forgets it all at once.
 */
export function useSigningTablet(urls: TabletProps['urls']) {
    const [view, setView] = useState<TabletView>(TABLET_START);
    const { busy, send, forget, held, hold } = useTabletMemory();
    // Each answer that lands draws its step anew: a PIN typed in vain does not stay on the keypad.
    const [landed, setLanded] = useState(0);
    const land = (next: TabletView) => {
        if (next.step === 'badge') {
            forget();
        }

        setLanded((count) => count + 1);
        setView(next);
    };

    const identify = async (pin: string) => {
        const answer = await send(urls.identify, {
            badge: held().badge,
            pin,
        });
        const listed = answer?.kind === 'ok' ? listedOf(answer.body) : null;

        if (answer !== null) {
            land(
                afterAnswer(
                    answer,
                    listed && { step: 'list', listed, notice: null },
                    { step: 'pin', notice: TABLET_NOTICES.wrongPin },
                ),
            );
        }
    };

    const open = async (row: TabletRow) => {
        const listed = 'listed' in view ? view.listed : null;
        const answer = await send(urls.open, {
            kind: row.kind,
            reference: row.reference,
        });
        const document = answer?.kind === 'ok' ? documentOf(answer.body) : null;

        if (answer !== null && listed !== null) {
            hold({ stroke: null });
            land(
                afterAnswer(
                    answer,
                    document && { step: 'document', listed, document },
                    null,
                ),
            );
        }
    };

    const sign = async (pin: string) => {
        const { badge, stroke } = held();
        const answer = await send(urls.sign, { badge, pin, stroke });
        const body = answer?.kind === 'ok' ? answer.body : {};
        const [signed, listed] = [signedOf(body), listedOf(body)];

        if (answer !== null && view.step === 'confirm') {
            land(
                afterAnswer(
                    answer,
                    signed && listed && { step: 'done', listed, signed },
                    { ...view, notice: TABLET_NOTICES.wrongPin },
                ),
            );
        }
    };

    return {
        view,
        busy,
        landed,
        badge: (code: string) => {
            hold({ badge: code });
            setView({ step: 'pin', notice: null });
        },
        identify: (pin: string) => void identify(pin),
        open: (row: TabletRow) => void open(row),
        list: () => {
            if ('listed' in view) {
                setView({ step: 'list', listed: view.listed, notice: null });
            }
        },
        traced: (stroke: StrokeInput) => {
            hold({ stroke });

            if (view.step === 'document') {
                setView({ ...view, step: 'confirm', notice: null });
            }
        },
        sign: (pin: string) => void sign(pin),
        /** Forgets the person at once: their badge, ticket, stroke, name and documents, and every answer on its way. */
        rest: () => land(TABLET_START),
    };
}

export type SigningTablet = ReturnType<typeof useSigningTablet>;
