import type { KioskAnswer } from '@/lib/attendance/kiosk-badge';
import type { SignableDocument } from '@/types';

/**
 * «Documentos por firmar» on the center's tablet: what its answers carry. Nothing of the person is kept anywhere but in the
 * page's memory, and only until the screen rests.
 */

type Json = Record<string, unknown>;

function isJson(value: unknown): value is Json {
    return typeof value === 'object' && value !== null && !Array.isArray(value);
}

/** A document waiting for the person's signature, as the list shows it. */
export type TabletRow = {
    kind: string;
    reference: string;
    title: string;
    label: string;
};

/** Who the badge and the PIN named, their documents on the tablet and the ticket of the next step. */
export type TabletListed = { name: string; documents: TabletRow[] };

function row(value: unknown): TabletRow[] {
    return isJson(value) &&
        typeof value['kind'] === 'string' &&
        typeof value['reference'] === 'string' &&
        typeof value['title'] === 'string' &&
        typeof value['label'] === 'string'
        ? [
              {
                  kind: value['kind'],
                  reference: value['reference'],
                  title: value['title'],
                  label: value['label'],
              },
          ]
        : [];
}

/** The ticket an answer hands out for the next step; null when it hands out none. */
export function ticketOf(body: Json): string | null {
    return typeof body['ticket'] === 'string' ? body['ticket'] : null;
}

/** The person and their documents in an answer of `identify`, `sign` or a refusal that lists them again; null otherwise. */
export function listedOf(body: Json): TabletListed | null {
    const { name, documents } = body;

    return typeof name === 'string' && Array.isArray(documents)
        ? { name, documents: documents.flatMap(row) }
        : null;
}

/** The document in an answer of `open`; null otherwise. */
export function documentOf(body: Json): SignableDocument | null {
    const document = body['document'];

    return isJson(document) &&
        typeof document['title'] === 'string' &&
        typeof document['text'] === 'string' &&
        (typeof document['fileSha256'] === 'string' ||
            document['fileSha256'] === null) &&
        typeof document['withStroke'] === 'boolean'
        ? {
              title: document['title'],
              text: document['text'],
              fileSha256: document['fileSha256'],
              withStroke: document['withStroke'],
          }
        : null;
}

/** The acta just recorded, as the tablet says it: the document's title and the acta's folio; null otherwise. */
export function signedOf(body: Json): { title: string; folio: string } | null {
    const signed = body['signed'];

    return isJson(signed) &&
        typeof signed['title'] === 'string' &&
        typeof signed['folio'] === 'string'
        ? { title: signed['title'], folio: signed['folio'] }
        : null;
}

/** What the tablet says when a step cannot go on, by its reason; the others get a general one. */
const PROBLEMS: Record<string, { title: string; text: string }> = {
    gone: {
        title: 'Esta pantalla ya no firma documentos',
        text: 'Pida a Recursos Humanos que la revise.',
    },
    throttled: {
        title: 'Demasiados intentos',
        text: 'Espere un minuto y vuelva a intentarlo.',
    },
    offline: {
        title: 'Sin conexión',
        text: 'Revise la conexión de la tableta y vuelva a intentarlo.',
    },
};

const GENERAL = {
    title: 'Algo salió mal',
    text: 'Vuelva a empezar con su gafete.',
};

export function tabletProblem(reason: string): { title: string; text: string } {
    return PROBLEMS[reason] ?? GENERAL;
}

/** Where the tablet stands: the badge, the PIN, the list, a document read, the PIN again, signed, or a problem. */
export type TabletView =
    | { step: 'badge'; notice: string | null }
    | { step: 'pin'; notice: string | null }
    | { step: 'list'; listed: TabletListed; notice: string | null }
    | { step: 'document'; listed: TabletListed; document: SignableDocument }
    | {
          step: 'confirm';
          listed: TabletListed;
          document: SignableDocument;
          notice: string | null;
      }
    | {
          step: 'done';
          listed: TabletListed;
          signed: { title: string; folio: string };
      }
    | { step: 'problem'; title: string; text: string };

export const TABLET_START: TabletView = { step: 'badge', notice: null };

export const TABLET_NOTICES = {
    startOver:
        'Pasó demasiado tiempo o su gafete cambió: escriba su gafete y su PIN otra vez.',
    wrongPin: 'El gafete o el PIN no coinciden. Escriba su PIN otra vez.',
    changed:
        'El documento cambió o ya no está por firmar. Si sigue en la lista, ábralo otra vez para leer su versión nueva.',
};

/**
 * Where an answer takes the tablet: `ok` when the step went through; `again` (the same step, with its notice) for a badge or a
 * PIN that is not recognized; back to the badge when the ticket died; back to the list when the document changed; otherwise a
 * problem.
 */
export function afterAnswer(
    answer: KioskAnswer,
    ok: TabletView | null,
    again: TabletView | null,
): TabletView {
    if (ok !== null) {
        return ok;
    }

    const refused = answer.kind === 'refused' ? answer : null;
    const listed = refused === null ? null : listedOf(refused.body);

    if (refused?.reason === 'not_recognized' && again !== null) {
        return again;
    }

    if (refused?.reason === 'start_over') {
        return { step: 'badge', notice: TABLET_NOTICES.startOver };
    }

    return listed === null
        ? { step: 'problem', ...tabletProblem(answer.kind) }
        : { step: 'list', listed, notice: TABLET_NOTICES.changed };
}
