import { describe, expect, it } from 'vitest';
import {
    afterAnswer,
    documentOf,
    listedOf,
    signedOf,
    TABLET_NOTICES,
    tabletProblem,
    ticketOf,
} from '@/lib/signatures/tablet';
import type { TabletView } from '@/lib/signatures/tablet';

const ROW = {
    kind: 'disclosure.policy',
    reference: 'p-1',
    title: 'Política',
    label: 'Acuse de política',
};
const LISTED = { name: 'Ana López', documents: [ROW] };
const PIN: TabletView = { step: 'pin', notice: TABLET_NOTICES.wrongPin };

describe('reading the answers', () => {
    it('reads the person and their documents, leaving out a row it cannot read', () => {
        expect(
            listedOf({ name: 'Ana López', documents: [ROW, { kind: 1 }, 'x'] }),
        ).toEqual(LISTED);
        expect(listedOf({ name: 'Ana López' })).toBeNull();
        expect(listedOf({ documents: [] })).toBeNull();
    });

    it('reads the ticket, or none', () => {
        expect(ticketOf({ ticket: 'abc' })).toBe('abc');
        expect(ticketOf({ ticket: 3 })).toBeNull();
    });

    it('reads the document opened, with or without a file', () => {
        const document = {
            title: 'Política',
            text: 'Texto',
            fileSha256: null,
            withStroke: true,
        };

        expect(documentOf({ document })).toEqual(document);
        expect(
            documentOf({ document: { ...document, fileSha256: 'f00' } }),
        ).toEqual({ ...document, fileSha256: 'f00' });
        expect(
            documentOf({ document: { ...document, fileSha256: 3 } }),
        ).toBeNull();
        expect(
            documentOf({ document: { ...document, withStroke: 'yes' } }),
        ).toBeNull();
        expect(documentOf({ document: [] })).toBeNull();
    });

    it('reads the acta just recorded', () => {
        expect(
            signedOf({ signed: { title: 'Política', folio: 'ACT-2026-1' } }),
        ).toEqual({ title: 'Política', folio: 'ACT-2026-1' });
        expect(signedOf({ signed: { title: 'Política' } })).toBeNull();
        expect(signedOf({})).toBeNull();
    });
});

describe('afterAnswer', () => {
    it('goes on when the step went through', () => {
        const ok: TabletView = { step: 'list', listed: LISTED, notice: null };

        expect(afterAnswer({ kind: 'ok', body: {} }, ok, PIN)).toBe(ok);
    });

    it('asks for the PIN again when the badge or the PIN is not recognized', () => {
        expect(
            afterAnswer(
                { kind: 'refused', reason: 'not_recognized', body: {} },
                null,
                PIN,
            ),
        ).toBe(PIN);
    });

    it('goes back to the badge when the ticket died', () => {
        expect(
            afterAnswer(
                { kind: 'refused', reason: 'start_over', body: {} },
                null,
                PIN,
            ),
        ).toEqual({ step: 'badge', notice: TABLET_NOTICES.startOver });
    });

    it('goes back to the list when the document changed', () => {
        expect(
            afterAnswer(
                {
                    kind: 'refused',
                    reason: 'changed',
                    body: { ...LISTED, ticket: 't' },
                },
                null,
                null,
            ),
        ).toEqual({
            step: 'list',
            listed: LISTED,
            notice: TABLET_NOTICES.changed,
        });
    });

    it('says what went wrong otherwise, never with anything of the person', () => {
        expect(afterAnswer({ kind: 'offline' }, null, PIN)).toEqual({
            step: 'problem',
            ...tabletProblem('offline'),
        });
        expect(
            afterAnswer(
                { kind: 'refused', reason: 'not_recognized', body: {} },
                null,
                null,
            ),
        ).toEqual({ step: 'problem', ...tabletProblem('refused') });
    });
});

describe('tabletProblem', () => {
    it('names the screen gone, too many tries and no connection; anything else, in general', () => {
        expect(tabletProblem('gone').title).toBe(
            'Esta pantalla ya no firma documentos',
        );
        expect(tabletProblem('throttled').title).toBe('Demasiados intentos');
        expect(tabletProblem('offline').title).toBe('Sin conexión');
        expect(tabletProblem('failed').title).toBe('Algo salió mal');
    });
});
