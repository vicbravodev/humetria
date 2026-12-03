import { describe, expect, it } from 'vite-plus/test';
import {
    byDay,
    failureText,
    fileSize,
    inboxBadge,
    inboxQuery,
    menuUnread,
    olderBatches,
    statusLine,
    windowLeft,
} from '@/lib/conversations';
import type { InboxRow, MessageRow } from '@/types/conversations';

const message = (overrides: Partial<MessageRow> = {}): MessageRow => ({
    id: 'm',
    direction: 'outbound',
    type: 'text',
    body: 'Hola',
    time: '10:02',
    day: 'Hoy',
    status: 'read',
    failure_cause: null,
    retryable: false,
    automatic: false,
    file: null,
    ...overrides,
});

const row = (overrides: Partial<InboxRow> = {}): InboxRow => ({
    id: 'c',
    company: 'Acme',
    contact_name: 'Ana',
    preview: 'Hola',
    time: '10:18',
    unread: 0,
    awaiting_reply: false,
    window_open: true,
    closed: false,
    ...overrides,
});

describe('conversations', () => {
    it('says how far a message of the staff went, and only when it is the staff’s', () => {
        expect(statusLine(message({ type: 'template' }))).toBe(
            'Plantilla · 10:02 · Leído',
        );
        expect(statusLine(message({ automatic: true, status: 'sent' }))).toBe(
            'Automático · 10:02 · Enviado',
        );
        expect(statusLine(message({ status: 'pending' }))).toBe(
            '10:02 · Enviando…',
        );
        expect(statusLine(message({ status: 'delivered' }))).toBe(
            '10:02 · Entregado',
        );
        expect(statusLine(message({ status: 'failed' }))).toBe('10:02');
        expect(
            statusLine(
                message({
                    direction: 'inbound',
                    type: 'button',
                    status: 'delivered',
                }),
            ),
        ).toBe('Botón · 10:02');
    });

    it('says why a send failed, and only that it failed when Meta gave no cause', () => {
        expect(failureText('rate_limited')).toBe(
            'No se envió: WhatsApp pidió esperar antes de enviar más mensajes.',
        );
        expect(failureText('timed_out')).toBe(
            'No se envió: Meta no contestó a tiempo y quizá sí llegó.',
        );
        expect(failureText(null)).toBe('No se envió.');
        expect(failureText('something_new')).toBe('No se envió.');
    });

    it('counts what is left of the window in hours and minutes', () => {
        expect(windowLeft(21 * 60 + 14)).toBe('21 h 14 min');
        expect(windowLeft(60)).toBe('1 h 0 min');
        expect(windowLeft(59)).toBe('59 min');
        expect(windowLeft(0)).toBe('0 min');
    });

    it('tells a row by what it waits for, the most urgent first', () => {
        expect(inboxBadge(row({ closed: true, unread: 2 }))).toEqual({
            label: 'Cerrada',
            variant: 'outline',
        });
        expect(inboxBadge(row({ unread: 2, awaiting_reply: true }))).toEqual({
            label: '2 sin leer',
            variant: 'default',
        });
        expect(inboxBadge(row({ awaiting_reply: true }))).toEqual({
            label: 'Sin contestar',
            variant: 'warning',
        });
        expect(inboxBadge(row({ window_open: false }))).toEqual({
            label: 'Ventana cerrada',
            variant: 'outline',
        });
        expect(inboxBadge(row())).toEqual({
            label: 'Contestada',
            variant: 'secondary',
        });
    });

    it('reads the messages from the oldest, under their day', () => {
        const days = byDay([
            message({ id: '3', day: 'Hoy' }),
            message({ id: '2', day: 'Ayer' }),
            message({ id: '1', day: 'Ayer' }),
        ]);

        expect(
            days.map(({ day, messages }) => [day, messages.map((m) => m.id)]),
        ).toEqual([
            ['Ayer', ['1', '2']],
            ['Hoy', ['3']],
        ]);
        expect(byDay([])).toEqual([]);
    });

    it('asks for the next 50 messages with the ones already on screen', () => {
        expect(olderBatches(50)).toBe(1);
        expect(olderBatches(51)).toBe(1);
        expect(olderBatches(100)).toBe(2);
    });

    it('writes a file size in KB below a megabyte, in MB from it', () => {
        expect(fileSize(240 * 1024)).toBe('240 KB');
        expect(fileSize(10)).toBe('1 KB');
        expect(fileSize(1024 * 1024)).toBe('1.0 MB');
        expect(fileSize(1.25 * 1024 * 1024)).toBe('1.3 MB');
    });

    it('names in the address only the tab and the search that are not the default', () => {
        expect(inboxQuery({ view: 'all', q: '  ' })).toEqual({});
        expect(inboxQuery({ view: 'unread', q: ' acme ' })).toEqual({
            view: 'unread',
            q: 'acme',
        });
    });
});

describe('menuUnread', () => {
    it('shows the loaded count, and no entry when it came back null', () => {
        expect(
            menuUnread({
                loaded: { unread: 3 },
                promised: false,
                history: false,
                last: null,
            }),
        ).toBe(3);
        expect(
            menuUnread({
                loaded: null,
                promised: false,
                history: true,
                last: 4,
            }),
        ).toBeNull();
    });

    it('promises the entry while WhatsApp is on, with the last count or 0', () => {
        expect(
            menuUnread({
                loaded: undefined,
                promised: true,
                history: false,
                last: null,
            }),
        ).toBe(0);
        expect(
            menuUnread({
                loaded: undefined,
                promised: true,
                history: false,
                last: 2,
            }),
        ).toBe(2);
    });

    it('while WhatsApp is off shows the entry before its count only if a count was seen', () => {
        expect(
            menuUnread({
                loaded: undefined,
                promised: false,
                history: true,
                last: null,
            }),
        ).toBeNull();
        expect(
            menuUnread({
                loaded: undefined,
                promised: false,
                history: true,
                last: 1,
            }),
        ).toBe(1);
    });

    it('shows nothing to whoever does not attend conversations', () => {
        expect(
            menuUnread({
                loaded: undefined,
                promised: false,
                history: false,
                last: 5,
            }),
        ).toBeNull();
    });
});
