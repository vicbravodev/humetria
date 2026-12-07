import { dayName, list } from '@/lib/attendance/correction-blocks';
import { correctionsQuery } from '@/lib/attendance/corrections';
import { markName } from '@/lib/attendance/next-step';
import type {
    CorrectionItem,
    CorrectionRow,
    OfflineMarkRow,
    Paginated,
} from '@/types';

/**
 * How a row of RH's queue of corrections reads (board CorreccionesLista): what is asked, from what to what, how long it
 * waits and whether that wait is urgent. The server sends the oldest first, so what waits longest is already at the top.
 */

/** Past this many days a request is no longer only blocking its week: it waits too long. */
export const URGENT_AFTER_DAYS = 3;

/** «09:00» of the server's local «Y-m-d H:i». */
const clock = (local: string): string => local.split(' ')[1] ?? '';

/** «Hoy», «1 día», «4 días». */
export function waitText(days: number): string {
    if (days <= 0) {
        return 'Hoy';
    }

    return days === 1 ? '1 día' : `${days} días`;
}

/** What the wait means: new today, waiting, or waiting more than three days (a pending request does not block the week). */
export function waitUrgency(days: number): {
    label: string;
    variant: 'secondary' | 'warning' | 'destructive';
} {
    if (days <= 0) {
        return { label: 'Nueva', variant: 'secondary' };
    }

    return days > URGENT_AFTER_DAYS
        ? { label: `Más de ${URGENT_AFTER_DAYS} días`, variant: 'destructive' }
        : { label: 'En espera', variant: 'warning' };
}

/** The first and the last of these local moments: «00:36–00:43», or the only one. */
const stretch = (moments: readonly string[]): string => {
    const first = clock(moments[0] ?? '');

    return moments.length > 1
        ? `${first}–${clock(moments.at(-1) ?? '')}`
        : first;
};

const added = (items: readonly CorrectionItem[]): string =>
    `agrega ${list(items.map((item) => `${markName(item.type).toLowerCase()} ${clock(item.requestedAt)}`))}`;

/** What a day of several marks changes, from what to what, and what it adds. */
function changeOf(items: readonly CorrectionItem[]): string {
    const moved = items.filter((item) => item.previousAt !== null);
    const missing = items.filter((item) => item.previousAt === null);
    const parts = [
        ...(moved.length === 0
            ? []
            : [
                  `${stretch(moved.map((item) => item.previousAt ?? ''))} → ${stretch(moved.map((item) => item.requestedAt))}`,
              ]),
        ...(missing.length === 0 ? [] : [added(missing)]),
    ];

    return parts.join(' · ');
}

/** «Corregir el miércoles 2 · 4 marcas» and «00:36–00:43 → 08:56–18:58»; of one mark, «Agregar su entrada del jueves 26». */
export function askText(row: Pick<CorrectionRow, 'day' | 'items'>): {
    title: string;
    change: string;
} {
    const [only] = row.items;
    const day = dayName(row.day);
    const verb = row.items.every((item) => item.previousAt === null)
        ? 'Agregar'
        : 'Corregir';

    if (row.items.length !== 1 || only === undefined) {
        return {
            title: `${verb} el ${day} · ${row.items.length} marcas`,
            change: changeOf(row.items),
        };
    }

    const name = markName(only.type).toLowerCase();
    const from =
        only.previousAt === null ? `Sin ${name}` : clock(only.previousAt);

    return {
        title: `${verb} su ${name} del ${day}`,
        change: `${from} → ${clock(only.requestedAt)}`,
    };
}

/** «27 de 60» and the requests before and after the one in view, on this page; none for one that is not on it. */
export function queuePosition(
    page: Pick<Paginated<{ id: string }>, 'data' | 'from' | 'total'>,
    selectedId: string | null,
): {
    position: number;
    total: number;
    previous: string | null;
    next: string | null;
} | null {
    const index = page.data.findIndex((row) => row.id === selectedId);

    if (index < 0) {
        return null;
    }

    return {
        position: (page.from ?? 1) + index,
        total: page.total,
        previous: page.data[index - 1]?.id ?? null,
        next: page.data[index + 1]?.id ?? null,
    };
}

/** What the row of a mark made without a connection knows: the time it counts and what bounded that time. */
export function offlineKnown(
    row: Pick<OfflineMarkRow, 'countedAt' | 'basis'>,
): string {
    const bound =
        row.basis === 'qr_window'
            ? 'dentro de la ventana del QR'
            : 'dentro del tiempo sin conexión probado';

    return `Cuenta ${clock(row.countedAt)} · ${bound}`;
}

/** Where the list stands: its tab, its search (and its filter of flags) and its page. */
export type QueueAt = {
    q: string;
    status: string;
    flags?: string;
    page: number;
};

/** The address of one row of the list, opened without losing the tab, the search nor the page. */
export function requestQuery(at: QueueAt, id: string): Record<string, string> {
    return {
        ...correctionsQuery(at),
        ...(at.page > 1 ? { page: String(at.page) } : {}),
        request: id,
    };
}

/** The columns of the list where it has the width (a container of 36 rem): who, what they ask, how long it waits, the arrow. */
export const CORRECTION_GRID =
    'gap-2 px-5 @xl:gap-4 @xl:grid-cols-[minmax(0,1.3fr)_minmax(0,1.5fr)_minmax(0,1fr)_1.25rem] @xl:items-center @xl:px-6';

/** Where the request in view stands in its list: «2 de 12» and its neighbours, with the list it belongs to. */
export type QueuePlace = QueueAt & {
    position: ReturnType<typeof queuePosition>;
};

/** The columns of a mark without a connection where the list has the width: who, the mark, what is known, its flags. */
export const OFFLINE_GRID =
    'gap-1 @xl:grid @xl:grid-cols-[minmax(0,1.3fr)_minmax(0,1fr)_minmax(0,1.6fr)_minmax(0,1fr)] @xl:items-center @xl:gap-4';
