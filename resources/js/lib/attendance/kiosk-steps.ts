import {
    agreementOf,
    kioskPerson,
    kioskWeek,
} from '@/lib/attendance/kiosk-badge';
import type {
    KioskAnswer,
    KioskPerson,
    KioskWeek,
} from '@/lib/attendance/kiosk-badge';
import { markRefusal, weekRefusal } from '@/lib/attendance/kiosk-flow';
import type { Agreement } from '@/lib/attendance/punch-agreement';

/** What the tablet shows, step by step; at rest, the QR of the center. */
export type KioskView =
    | { step: 'rest' }
    /** `kept`: the step that died was the objection, whose reason waits to be sent again. */
    | { step: 'badge'; again: boolean; kept?: true }
    | { step: 'pin'; purpose: 'identify' | 'choose' | 'repeat' }
    | { step: 'agreement'; agreement: Agreement }
    | { step: 'greeting'; refusal: string | null }
    | { step: 'marked'; type: string; time: string; flag: string | null }
    | { step: 'week'; week: KioskWeek; refusal: string | null }
    | { step: 'problem'; reason: string };

/** A step after the PIN, by the end of its address (`a/{slug}/kiosk/…`). */
export type KioskPath =
    | 'accept'
    | 'mark'
    | 'week'
    | 'week/confirm'
    | 'week/dispute';

/**
 * Where an answer leaves the tablet: what it shows, the person as the server tells it now, the ticket of the next step (none
 * when the server gave none), whether the step must be replayed after the badge and the PIN again (`start_over`), and whether
 * the page must load again (the screen revoked, or the page expired).
 */
export type KioskOutcome = {
    view: KioskView;
    person: KioskPerson | null;
    ticket: string | null;
    replay: boolean;
    reload: boolean;
};

function outcome(
    view: KioskView,
    person: KioskPerson | null,
    ticket: string | null = null,
): KioskOutcome {
    return { view, person, ticket, replay: false, reload: false };
}

function ticketOf(body: Record<string, unknown>): string | null {
    return typeof body['ticket'] === 'string' ? body['ticket'] : null;
}

/**
 * What every step does with an answer that is not its own: reload (the screen revoked, the page expired), too many tries, no
 * connection, a failure, or a dead ticket (`start_over`): the badge and the PIN again, then the step replayed.
 */
function common(answer: Exclude<KioskAnswer, { kind: 'ok' }>): KioskOutcome {
    if (answer.kind === 'gone' || answer.kind === 'expired') {
        return { ...outcome({ step: 'rest' }, null), reload: true };
    }

    return answer.kind === 'refused'
        ? { ...outcome({ step: 'badge', again: true }, null), replay: true }
        : outcome({ step: 'problem', reason: answer.kind }, null);
}

/** Where the person goes once named: the agreement while it waits for them, or the greeting. */
function welcome(person: KioskPerson): KioskView {
    return person.agreement === null
        ? { step: 'greeting', refusal: null }
        : { step: 'agreement', agreement: person.agreement };
}

/**
 * The answer to the badge and the PIN (`identify`, or `first` the first time): the person and where they go. Every way the
 * badge or the PIN fails is told the same.
 */
export function opened(answer: KioskAnswer): KioskOutcome {
    if (answer.kind === 'refused') {
        return outcome({ step: 'problem', reason: 'not_recognized' }, null);
    }

    if (answer.kind !== 'ok') {
        return common(answer);
    }

    const person = kioskPerson(answer.body);

    return person === null
        ? outcome({ step: 'problem', reason: 'failed' }, null)
        : outcome(welcome(person), person, ticketOf(answer.body));
}

/** What the step's request was about, to read its answer. */
export type StepContext = {
    person: KioskPerson;
    week: KioskWeek | null;
    /** The mark asked for. */
    type: string;
};

function done(
    path: KioskPath,
    body: Record<string, unknown>,
    context: StepContext,
): KioskOutcome {
    const ticket = ticketOf(body);

    if (path === 'accept' || path === 'mark') {
        const person = kioskPerson(body) ?? context.person;
        const flag = typeof body['flag'] === 'string' ? body['flag'] : null;

        return path === 'accept'
            ? outcome(welcome(person), person, ticket)
            : outcome(
                  {
                      step: 'marked',
                      type: context.type,
                      time: person.marks.at(-1)?.time ?? '',
                      flag,
                  },
                  person,
                  ticket,
              );
    }

    const week = kioskWeek(body);

    return week === null
        ? outcome({ step: 'problem', reason: 'failed' }, context.person)
        : outcome(
              { step: 'week', week, refusal: null },
              context.person,
              ticket,
          );
}

function refusedMark(reason: string, body: Record<string, unknown>): KioskView {
    const agreement = agreementOf(body['agreement']);

    if (agreement !== null) {
        return { step: 'agreement', agreement };
    }

    return reason === 'invalid'
        ? { step: 'problem', reason: 'failed' }
        : { step: 'greeting', refusal: markRefusal(reason) };
}

function refused(
    path: KioskPath,
    answer: Extract<KioskAnswer, { kind: 'refused' }>,
    context: StepContext,
): KioskOutcome {
    const { reason, body } = answer;
    const ticket = ticketOf(body);
    const next = Array.isArray(body['next'])
        ? body['next'].filter((type: unknown) => typeof type === 'string')
        : context.person.next;
    const person = { ...context.person, next };

    if (path === 'accept' || path === 'mark') {
        return outcome(refusedMark(reason, body), person, ticket);
    }

    const week = kioskWeek(body['week']) ?? context.week;

    return week === null
        ? outcome({ step: 'problem', reason: 'failed' }, person, ticket)
        : outcome(
              { step: 'week', week, refusal: weekRefusal(reason) },
              person,
              ticket,
          );
}

/** The answer to a step after the PIN: what the tablet shows next, with the ticket of the step after it. */
export function stepped(
    path: KioskPath,
    answer: KioskAnswer,
    context: StepContext,
): KioskOutcome {
    if (answer.kind === 'ok') {
        return done(path, answer.body, context);
    }

    return answer.kind === 'refused' && answer.reason !== 'start_over'
        ? refused(path, answer, context)
        : again(path, answer);
}

/** A dead ticket on a step: the badge and the PIN again; on the objection, its reason waits and the badge step says so. */
function again(
    path: KioskPath,
    answer: Exclude<KioskAnswer, { kind: 'ok' }>,
): KioskOutcome {
    const result = common(answer);

    return path === 'week/dispute' && result.view.step === 'badge'
        ? { ...result, view: { ...result.view, kept: true } }
        : result;
}
