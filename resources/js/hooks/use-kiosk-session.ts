import { useRef } from 'react';
import { kioskPost } from '@/lib/attendance/kiosk-badge';
import type {
    KioskAnswer,
    KioskPerson,
    KioskWeek,
} from '@/lib/attendance/kiosk-badge';
import { opened, stepped } from '@/lib/attendance/kiosk-steps';
import type {
    KioskOutcome,
    KioskPath,
    KioskView,
} from '@/lib/attendance/kiosk-steps';

/** A step after the PIN, kept while its ticket is spent: replayed when the ticket was dead and the person identifies again. */
type Pending = { path: KioskPath; body: Record<string, unknown>; name: string };

type Memory = {
    badge: string;
    chosen: string;
    person: KioskPerson | null;
    week: KioskWeek | null;
    ticket: string | null;
    pending: Pending | null;
    type: string;
};

const BLANK: Memory = {
    badge: '',
    chosen: '',
    person: null,
    week: null,
    ticket: null,
    pending: null,
    type: '',
};

/**
 * What the tablet holds of the person between two steps, in memory only (the badge, the PIN chosen, who they are, their week,
 * the ticket, the step to replay), and the requests that move it. `forget` drops it all and every answer still on its way.
 */
export function useKioskSession(
    base: string,
    show: (view: KioskView) => void,
    working: (busy: boolean) => void,
) {
    const memory = useRef<Memory>({ ...BLANK });
    const round = useRef(0);

    const send = async (
        path: string,
        body: Record<string, unknown>,
    ): Promise<KioskAnswer | null> => {
        const mine = round.current;
        working(true);
        const answer = await kioskPost(`${base}/${path}`, body);

        if (mine !== round.current) {
            return null;
        }

        working(false);

        return answer;
    };

    const land = (result: KioskOutcome, keep: boolean) => {
        if (result.reload) {
            window.location.reload();

            return;
        }

        const kept = memory.current;
        memory.current = {
            ...kept,
            person: result.person,
            week: result.view.step === 'week' ? result.view.week : kept.week,
            ticket: result.ticket,
            pending: keep && result.replay ? kept.pending : null,
        };
        show(result.view);
    };

    const step = async (path: KioskPath, body: Record<string, unknown>) => {
        const { person, ticket, week, type } = memory.current;

        if (person === null || ticket === null) {
            return;
        }

        memory.current.pending = { path, body, name: person.name };
        const answer = await send(path, { ...body, ticket });

        if (answer !== null) {
            land(stepped(path, answer, { person, week, type }), true);
        }
    };

    const identify = async (path: 'identify' | 'first', pin: string) => {
        const { badge, chosen, pending } = memory.current;
        const answer = await send(
            path,
            path === 'first'
                ? { badge, pin: chosen, pin_confirmation: pin }
                : { badge, pin },
        );

        if (answer === null) {
            return;
        }

        const result = opened(answer);
        land(result, false);

        // The step whose ticket died, replayed for the same person only: never what someone else left on the screen.
        if (pending !== null && result.person?.name === pending.name) {
            await step(pending.path, pending.body);
        }
    };

    return {
        step,
        /** Keeps the badge read, the PIN chosen the first time or the mark asked for, until the screen rests. */
        hold: (patch: Partial<Pick<Memory, 'badge' | 'chosen' | 'type'>>) => {
            memory.current = { ...memory.current, ...patch };
        },
        chosen: () => memory.current.chosen,
        person: () => memory.current.person,
        identify,
        forget: () => {
            round.current += 1;
            memory.current = { ...BLANK };
            working(false);
        },
    };
}
