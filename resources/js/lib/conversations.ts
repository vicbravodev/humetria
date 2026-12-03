import type {
    InboxFilters,
    InboxRow,
    MessageRow,
    MessageStatus,
} from '@/types/conversations';

/** Messages per «Ver mensajes anteriores»: the server's batch (ConversationPages::MESSAGES_PER_BATCH). */
export const MESSAGES_PER_BATCH = 50;

/** The props the open conversation refreshes: on the poll, after a send and after the read. */
export const OPEN_PROPS = ['conversation', 'messages', 'inbox', 'counts'];

/** Why Meta did not take a message, as the staff reads it under the bubble. */
const FAILURES: Record<string, string> = {
    rate_limited: 'WhatsApp pidió esperar antes de enviar más mensajes',
    server_error: 'Meta tuvo un error y quizá sí llegó',
    unknown_error: 'no supimos si llegó',
    timed_out: 'Meta no contestó a tiempo y quizá sí llegó',
    outside_window: 'pasaron 24 h desde su último mensaje',
    no_whatsapp_account: 'ese número no tiene WhatsApp',
    template_not_approved: 'Meta aún no aprueba la plantilla',
    opted_out: 'la persona pidió no recibir mensajes',
    paused: 'WhatsApp estaba en pausa',
    disabled: 'WhatsApp está apagado',
    spam_limited: 'Meta limitó el número por posible spam',
    ecosystem_blocked: 'Meta bloqueó el envío',
    marketing_limited: 'Meta limita los mensajes de promoción a esta persona',
};

const STATUSES: Record<MessageStatus, string> = {
    pending: 'Enviando…',
    sent: 'Enviado',
    delivered: 'Entregado',
    read: 'Leído',
    failed: 'No se envió',
};

/** «No se envió: …», with the cause when Meta gave one. */
export function failureText(cause: string | null): string {
    const reason = cause === null ? undefined : FAILURES[cause];

    return reason === undefined ? 'No se envió.' : `No se envió: ${reason}.`;
}

/** The line under a bubble: what kind of message it is, when, and how far it went (only the staff's). */
export function statusLine(message: MessageRow): string {
    const kind =
        message.type === 'template'
            ? 'Plantilla'
            : message.automatic
              ? 'Automático'
              : message.type === 'button'
                ? 'Botón'
                : null;
    const parts = [kind, message.time];

    if (message.direction === 'outbound' && message.status !== 'failed') {
        parts.push(STATUSES[message.status]);
    }

    return parts.filter((part) => part !== null).join(' · ');
}

/** What is left of the 24 h to answer with free text: «21 h 14 min», or «14 min» in its last hour. */
export function windowLeft(minutes: number): string {
    const hours = Math.floor(minutes / 60);
    const rest = minutes % 60;

    return hours === 0 ? `${rest} min` : `${hours} h ${rest} min`;
}

export type InboxBadge = {
    label: string;
    variant: 'default' | 'warning' | 'secondary' | 'outline';
};

/** What a row of the list waits for, the most urgent first: closed, unread, unanswered, window closed or answered. */
export function inboxBadge(row: InboxRow): InboxBadge {
    if (row.closed) {
        return { label: 'Cerrada', variant: 'outline' };
    }

    if (row.unread > 0) {
        return { label: `${row.unread} sin leer`, variant: 'default' };
    }

    if (row.awaiting_reply) {
        return { label: 'Sin contestar', variant: 'warning' };
    }

    return row.window_open
        ? { label: 'Contestada', variant: 'secondary' }
        : { label: 'Ventana cerrada', variant: 'outline' };
}

export type MessageDay = { day: string; messages: MessageRow[] };

/** The messages as the conversation reads them, the oldest first, under the day each was written. */
export function byDay(newestFirst: MessageRow[]): MessageDay[] {
    const days: MessageDay[] = [];

    for (const message of [...newestFirst].reverse()) {
        const last = days.at(-1);

        if (last?.day === message.day) {
            last.messages.push(message);
        } else {
            days.push({ day: message.day, messages: [message] });
        }
    }

    return days;
}

/** The batches of older messages to ask for, so the next 50 come with those already on screen. */
export function olderBatches(loaded: number): number {
    return Math.floor(loaded / MESSAGES_PER_BATCH);
}

/** «240 KB» or «1.2 MB». */
export function fileSize(bytes: number): string {
    return bytes < 1024 * 1024
        ? `${Math.max(1, Math.round(bytes / 1024))} KB`
        : `${(bytes / (1024 * 1024)).toFixed(1)} MB`;
}

/** The list's address for its filters: the default tab and an empty search are not named, and never a conversation. */
export function inboxQuery(
    filters: InboxFilters,
): Partial<Record<keyof InboxFilters, string>> {
    const q = filters.q.trim();

    return {
        ...(filters.view === 'all' ? {} : { view: filters.view }),
        ...(q === '' ? {} : { q }),
    };
}

/** What the menu knows of the unread conversations on a page: the deferred count and the group it comes in. */
export type MenuCount = {
    /** The count once loaded; null: WhatsApp is off and nothing was ever held, no entry; undefined: not loaded (or not shared). */
    loaded: { unread: number } | null | undefined;
    /** It comes in the group of WhatsApp on: the entry is there from the start. */
    promised: boolean;
    /** It comes in the group of WhatsApp off: the entry is there only if the count says so. */
    history: boolean;
    /** The count of the last page, so the entry neither flashes nor jumps between visits. */
    last: number | null;
};

/** The count of the menu's «Conversaciones», or null for no entry. */
export function menuUnread({
    loaded,
    promised,
    history,
    last,
}: MenuCount): number | null {
    if (loaded !== undefined) {
        return loaded?.unread ?? null;
    }

    if (promised) {
        return last ?? 0;
    }

    return history ? last : null;
}

/** Whether this browser can show notices at all (not every one has the Notification API). */
function browserNotices(): boolean {
    return typeof window !== 'undefined' && 'Notification' in window;
}

/** The browser refused, or cannot show, notices of this page: «Navegador» would tell nothing. */
export function browserNoticesBlocked(): boolean {
    return !browserNotices() || Notification.permission === 'denied';
}

/** Asks the browser to let this page show notices (in the click that turned «Navegador» on); true once it may. */
export async function askBrowserNotices(): Promise<boolean> {
    if (!browserNotices()) {
        return false;
    }

    if (Notification.permission === 'default') {
        return (await Notification.requestPermission()) === 'granted';
    }

    return Notification.permission === 'granted';
}

/** Whether the browser tells the person: the unread conversations went up since the console last read them, and they want it. */
export function noticeRaised(
    previous: number | null,
    next: number,
    wanted: boolean,
): boolean {
    return wanted && previous !== null && next > previous;
}
