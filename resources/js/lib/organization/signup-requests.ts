import { readablePhone } from '@/lib/phone';
import type { PlanLimit, SignupNotice, SignupRequestTab } from '@/types';

/** The company's clock: what «hoy» and «ayer» mean on the inbox, wherever RH opens it. */
const ZONE = 'America/Mexico_City';

const MONTHS = [
    'ene',
    'feb',
    'mar',
    'abr',
    'may',
    'jun',
    'jul',
    'ago',
    'sep',
    'oct',
    'nov',
    'dic',
];

/** Year, month, day, hour and minute of a moment on the company's clock. */
function local(moment: Date): {
    day: string;
    year: number;
    month: number;
    date: number;
    clock: string;
} {
    const parts = new Intl.DateTimeFormat('en-CA', {
        timeZone: ZONE,
        year: 'numeric',
        month: '2-digit',
        day: '2-digit',
        hour: '2-digit',
        minute: '2-digit',
        hourCycle: 'h23',
    }).formatToParts(moment);
    const part = (type: Intl.DateTimeFormatPartTypes): string =>
        parts.find((piece) => piece.type === type)?.value ?? '0';
    const [year, month, date] = [part('year'), part('month'), part('day')];

    return {
        day: `${year}-${month}-${date}`,
        year: Number(year),
        month: Number(month),
        date: Number(date),
        clock: `${Number(part('hour'))}:${part('minute')}`,
    };
}

/** «Hoy, 9:12», «Ayer, 18:05», «10 dic, 7:48» or, another year, «3 nov 2025, 12:00»: when a request arrived. */
export function sentLabel(iso: string, now: Date = new Date()): string {
    const sent = local(new Date(iso));
    const today = local(now);
    const yesterday = local(new Date(now.getTime() - 86_400_000));

    if (sent.day === today.day) {
        return `Hoy, ${sent.clock}`;
    }

    if (sent.day === yesterday.day) {
        return `Ayer, ${sent.clock}`;
    }

    const year = sent.year === today.year ? '' : ` ${sent.year}`;

    return `${sent.date} ${MONTHS[sent.month - 1]}${year}, ${sent.clock}`;
}

/** «hoy a las 9:12», «ayer a la 1:05», «el 10 dic a las 7:48»: when a request arrived, inside a sentence. */
export function sentPhrase(iso: string, now: Date = new Date()): string {
    const sent = local(new Date(iso));
    const today = local(now);
    const yesterday = local(new Date(now.getTime() - 86_400_000));
    const hour = `${sent.clock.startsWith('1:') ? 'a la' : 'a las'} ${sent.clock}`;

    if (sent.day === today.day) {
        return `hoy ${hour}`;
    }

    if (sent.day === yesterday.day) {
        return `ayer ${hour}`;
    }

    const year = sent.year === today.year ? '' : ` ${sent.year}`;

    return `el ${sent.date} ${MONTHS[sent.month - 1]}${year} ${hour}`;
}

/** What a request may repeat, in a line of the inbox: «Mismo celular que Juan Pérez Salazar». */
export function noticeText(notice: SignupNotice | null): string | null {
    if (notice === null) {
        return null;
    }

    if (notice.kind === 'repeated') {
        return 'Ya envió otra solicitud';
    }

    if (notice.name === null) {
        return 'Puede estar repetido';
    }

    if (notice.field === 'email') {
        return `${notice.name} ya tiene ese correo${notice.deactivated ? ' (dado de baja)' : ''}`;
    }

    return notice.field === 'mobile'
        ? `Mismo celular que ${notice.name}`
        : `Mismo nombre que ${notice.name}, en este centro`;
}

/** How to reach the person, under the name: the mobile as people read it, else the email. */
export function contactLine(row: {
    mobile: string | null;
    email: string | null;
}): string | null {
    return row.mobile === null ? row.email : readablePhone(row.mobile);
}

const TAB_WORDS: Record<SignupRequestTab, [string, string]> = {
    pending: ['por revisar', 'por revisar'],
    repeated: ['repetida', 'repetidas'],
    approved: ['aprobada', 'aprobadas'],
    rejected: ['rechazada', 'rechazadas'],
};

/** «5 de 15 por revisar»: how many of its tab the page shows. */
export function tabCountLine(
    tab: SignupRequestTab,
    shown: number,
    total: number,
): string {
    const [one, many] = TAB_WORDS[tab];

    return `${shown} de ${total} ${total === 1 ? one : many}`;
}

/** The inbox's query as the server reads it: the tab unless it is the first, the text when there is some, the link when chosen. */
export function requestsQuery(filters: {
    tab: string;
    q: string;
    link: string;
}): Partial<Record<'tab' | 'q' | 'link', string>> {
    const q = filters.q.trim();

    return {
        ...(filters.tab === 'pending' ? {} : { tab: filters.tab }),
        ...(q === '' ? {} : { q }),
        ...(filters.link === '' ? {} : { link: filters.link }),
    };
}

/**
 * Why the chosen requests cannot be approved at once: the plan has fewer seats left than chosen, and nothing is approved
 * until RH takes some out. Null when they fit (or the plan has no limit).
 */
export function bulkLimit(
    chosen: number,
    limit: PlanLimit | null,
): string | null {
    if (limit === null || chosen <= limit.remaining) {
        return null;
    }

    if (limit.remaining <= 0) {
        return `Tu plan ya cubre a todas las personas que incluye. Quita las ${chosen} de la selección o pide una ampliación.`;
    }

    const people = limit.remaining === 1 ? 'persona' : 'personas';

    return `Tu plan tiene lugar para ${limit.remaining} ${people} más. Quita ${chosen - limit.remaining} de la selección o pide una ampliación.`;
}
