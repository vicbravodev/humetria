import { describeDate } from '@/lib/calendar-date';

/**
 * Who of the company has an invoice accounting looked up by its folio (C-08), as the server answers: the request and which
 * of its receipts (1-based, as the review counts what was spent), whose «Por enviar» and since which day (Y-m-d), or
 * nobody. Never the amount nor anything else of the expense.
 */
export type ExpenseInvoiceLookup =
    | {
          found: 'request';
          requestId: string;
          name: string;
          kindLabel: string;
          statusLabel: string;
          line: number;
      }
    | { found: 'draft'; name: string; since: string }
    | { found: 'none' };

/** The folio as the SAT writes it (and the server reads it): without spaces, around it or inside, and in capitals. */
export function normalizeFolio(typed: string): string {
    return typed.replace(/\s+/g, '').toUpperCase();
}

/**
 * What a lookup by folio says, in words: the person's name apart (`before`, `name`, `after`), so the page can mask it, and
 * of a request what it is, where it stands and which receipt («Partida N»).
 */
export function invoiceLookupText(result: ExpenseInvoiceLookup): {
    before: string;
    name: string | null;
    after: string;
    detail: string | null;
} {
    switch (result.found) {
        case 'request':
            return {
                before: 'Está en la solicitud de ',
                name: result.name,
                after: '.',
                detail: `${result.kindLabel} · ${result.statusLabel} · Partida ${result.line}`,
            };
        case 'draft':
            return {
                before: 'Está en «Por enviar» de ',
                name: result.name,
                after: ` desde el ${describeDate(result.since) ?? result.since}.`,
                detail: null,
            };
        case 'none':
            return {
                before: 'Nadie la tiene; queda libre.',
                name: null,
                after: '',
                detail: null,
            };
    }
}
