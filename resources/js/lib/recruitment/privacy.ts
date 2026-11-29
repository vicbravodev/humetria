import { fromCalendarDate } from '@/lib/calendar-date';
import type { BadgeVariant, PrivacyTab } from '@/types';

export const PRIVACY_TABS: {
    tab: PrivacyTab;
    label: string;
    needsAction?: boolean;
}[] = [
    { tab: 'open', label: 'Solicitudes', needsAction: true },
    { tab: 'answered', label: 'Atendidas' },
    { tab: 'blocked', label: 'Bloqueados' },
];

/** An ARCO request is close to its due day with this many days or fewer left (as Humi counts it). */
const SOON = 5;

const DAY = 86_400_000;

/** The natural days from `today` to `dueOn` (both Y-m-d): 0 on the day itself, negative once past it. */
export function daysLeft(dueOn: string, today: string): number {
    const due = fromCalendarDate(dueOn);
    const now = fromCalendarDate(today);

    return due === undefined || now === undefined
        ? 0
        : Math.round(
              (Date.UTC(due.getFullYear(), due.getMonth(), due.getDate()) -
                  Date.UTC(now.getFullYear(), now.getMonth(), now.getDate())) /
                  DAY,
          );
}

const days = (count: number) => (count === 1 ? '1 día' : `${count} días`);

/** The 20-day clock written out: «Faltan 4 días», «Vence hoy», «Venció hace 2 días». */
export function dueBadge(
    dueOn: string,
    today: string,
): { label: string; variant: BadgeVariant } {
    const left = daysLeft(dueOn, today);

    if (left < 0) {
        return { label: `Venció hace ${days(-left)}`, variant: 'destructive' };
    }

    const label =
        left === 0
            ? 'Vence hoy'
            : left === 1
              ? 'Falta 1 día'
              : `Faltan ${left} días`;

    return { label, variant: left <= SOON ? 'warning' : 'secondary' };
}

/** The line of the request due first, when it is close: «La solicitud de acceso a sus datos de Itzel Garza vence en 4 días.» */
export function urgentNotice(
    request: { who: string; kind: string; dueOn: string } | undefined,
    today: string,
): string | null {
    if (request === undefined) {
        return null;
    }

    const left = daysLeft(request.dueOn, today);

    if (left > SOON) {
        return null;
    }

    const when =
        left < 0
            ? `venció hace ${days(-left)}`
            : left === 0
              ? 'vence hoy'
              : left === 1
                ? 'vence mañana'
                : `vence en ${days(left)}`;

    return `La solicitud de ${request.kind.charAt(0).toLowerCase()}${request.kind.slice(1)} de ${request.who} ${when}.`;
}

/** The query of the list, without what is empty. */
export function privacyQuery(filters: {
    q: string;
    tab: PrivacyTab;
}): Partial<Record<'q' | 'tab', string>> {
    return {
        ...(filters.tab === 'open' ? {} : { tab: filters.tab }),
        ...(filters.q === '' ? {} : { q: filters.q }),
    };
}

/**
 * Why a request answered by RH is still owed (R28): its answer has not reached the person yet. Null while unanswered, and
 * once delivered.
 */
export function deliveryNote(request: {
    answeredOn: string | null;
    delivered: boolean;
    deliveryFailed: boolean;
    noEmail: boolean;
}): string | null {
    if (request.answeredOn === null || request.delivered) {
        return null;
    }

    const why = request.noEmail
        ? 'sin correo: registra cómo se la entregaste'
        : request.deliveryFailed
          ? 'el correo no salió'
          : 'el correo está por salir';

    return `Respondida el ${request.answeredOn}; ${why}`;
}

/**
 * What the notice of the request due first offers: to answer one not answered yet, or to follow up an answer that has not
 * reached the person (send it again, or record how it was delivered). It never answers twice.
 */
export function urgentFollowUp(request: {
    answeredOn: string | null;
}): 'answer' | 'deliver' {
    return request.answeredOn === null ? 'answer' : 'deliver';
}
