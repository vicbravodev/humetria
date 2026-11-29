import { fromCalendarDate } from '@/lib/calendar-date';
import { mxnWithCode, centsOf } from '@/lib/mxn';
import { pesosWithCode } from '@/lib/expenses/pesos';
import { satLabel } from '@/lib/expenses/sat';
import { shortDate, shortSpan } from '@/lib/leave/format';
import { countOf } from '@/lib/plural';
import type {
    ExpenseBalance,
    ExpenseSatStatus,
    PortalExpenseLine,
    ReviewExpenseLine,
} from '@/types';

/** The tone of a badge of the review, as `Badge` names its variants. */
export type ReviewTone =
    | 'warning'
    | 'outline'
    | 'success'
    | 'destructive'
    | 'secondary';

/** One thing the automatic review says of a receipt: a short badge and its sentence. */
export type ReviewCheck = { tone: ReviewTone; label: string; text: string };

const DAY = 24 * 60 * 60 * 1000;

/** «Faltan 4 días», «Falta 1 día», «Vence hoy», «Venció hace 3 días»: until the day to prove it, both Y-m-d. */
export function daysLeftText(today: string, due: string): string {
    const from = fromCalendarDate(today);
    const to = fromCalendarDate(due);

    if (from === undefined || to === undefined) {
        return '';
    }

    const days = Math.round((to.getTime() - from.getTime()) / DAY);

    if (days === 0) {
        return 'Vence hoy';
    }

    return days > 0
        ? `${days === 1 ? 'Falta' : 'Faltan'} ${countOf(days, 'día', 'días')}`
        : `Venció hace ${countOf(-days, 'día', 'días')}`;
}

const SAT_TEXT: Record<ExpenseSatStatus, [ReviewTone, string]> = {
    pending: [
        'secondary',
        'Se consulta en segundo plano; no detiene la revisión.',
    ],
    valid: ['success', 'La factura está vigente.'],
    cancelled: [
        'destructive',
        'La factura está cancelada: revísala antes de aceptarla.',
    ],
    not_found: [
        'destructive',
        'El SAT no la encuentra: revisa el folio fiscal antes de aceptarla.',
    ],
    unavailable: [
        'secondary',
        'Se volverá a consultar; no detiene la revisión.',
    ],
};

function overCheck(line: ReviewExpenseLine): ReviewCheck | null {
    const amount = centsOf(line.amount);
    const cap = line.cap === null ? null : centsOf(line.cap);

    if (
        amount === null ||
        cap === null ||
        amount <= cap ||
        line.accepted !== null
    ) {
        return null;
    }

    const which = line.deductible
        ? line.category
        : `${line.category} sin factura`;

    return {
        tone: 'warning',
        label: 'Excede',
        text: `Tope de ${which}: ${mxnWithCode(cap)}. Se pasa por ${mxnWithCode(amount - cap)}.`,
    };
}

/** A receipt without invoice marked because its request adds up past its cap without invoice per request (C-17). */
function requestOverCheck(line: ReviewExpenseLine): ReviewCheck | null {
    const total = centsOf(line.noInvoiceRequest?.total ?? '');
    const cap = centsOf(line.noInvoiceRequest?.cap ?? '');

    if (!line.exceedsPolicy || total === null || cap === null || total <= cap) {
        return null;
    }

    return {
        tone: 'warning',
        label: 'Excede',
        text: `Sin factura, la solicitud suma ${mxnWithCode(total)}; su tope por solicitud es ${mxnWithCode(cap)}. Se pasa por ${mxnWithCode(total - cap)}.`,
    };
}

function datesCheck(
    line: ReviewExpenseLine,
    trip: { startsOn: string; endsOn: string },
): ReviewCheck | null {
    if (line.spentOn === null) {
        return null;
    }

    const within = line.spentOn >= trip.startsOn && line.spentOn <= trip.endsOn;

    return within
        ? {
              tone: 'success',
              label: 'En fechas',
              text: `El gasto es del ${shortDate(line.spentOn)}, dentro de las fechas de la solicitud.`,
          }
        : {
              tone: 'warning',
              label: 'Fuera de fechas',
              text: `El gasto es del ${shortDate(line.spentOn)}, fuera de las fechas de la solicitud (${shortSpan(trip.startsOn, trip.endsOn)}).`,
          };
}

/**
 * What the automatic review says of a receipt, in plain words: what was recognized of it, whether it is over its cap and
 * by how much, without invoice (not deductible), what the SAT answered, the part of the invoice claimed, and whether it is
 * of the days of the request. Informative: it never decides for accounting.
 */
export function reviewChecks(
    line: ReviewExpenseLine,
    trip: { startsOn: string; endsOn: string },
): ReviewCheck[] {
    const sat =
        line.sat === null
            ? null
            : {
                  tone: SAT_TEXT[line.sat][0],
                  label: satLabel(line.sat),
                  text: SAT_TEXT[line.sat][1],
              };
    const checks: (ReviewCheck | null)[] = [
        line.accepted === null
            ? null
            : {
                  tone: 'success',
                  label: 'Aceptado hasta el tope',
                  text: `Se reconocieron ${pesosWithCode(line.accepted)} de ${pesosWithCode(line.amount)}; la diferencia la cubre la persona.`,
              },
        overCheck(line),
        requestOverCheck(line),
        line.deductible
            ? null
            : {
                  tone: 'outline',
                  label: 'Sin CFDI',
                  text: 'No es deducible: no trae factura.',
              },
        sat,
        line.invoiceTotal === null
            ? null
            : {
                  tone: 'secondary',
                  label: 'Parte de la factura',
                  text: `La factura es por ${pesosWithCode(line.invoiceTotal)}; se reclaman ${pesosWithCode(line.amount)}.`,
              },
        datesCheck(line, trip),
    ];

    return checks.filter((check) => check !== null);
}

/** Tenths of a percent of `part` in `whole`, as the bar takes them («66.4»). */
function share(part: number, whole: number): string {
    return ((part / whole) * 100).toFixed(1);
}

/**
 * The balance as one bar: accepted, to review and what would be left over, each as long as what it weighs of what was
 * given (or of what was spent, when that is more). Nothing to draw without any of it.
 */
export function balanceSegments(
    balance: ExpenseBalance,
): { key: string; label: string; percent: string; tone: string }[] {
    const accepted = centsOf(balance.accepted) ?? 0;
    const pending = centsOf(balance.pending) ?? 0;
    const rest = balance.short ? 0 : (centsOf(balance.rest) ?? 0);
    const whole = accepted + pending + rest;

    if (whole === 0) {
        return [];
    }

    return [
        {
            key: 'accepted',
            label: 'Aceptado',
            cents: accepted,
            tone: 'bg-chart-1',
        },
        {
            key: 'pending',
            label: 'Por revisar',
            cents: pending,
            tone: 'bg-chart-2',
        },
        { key: 'rest', label: 'Sobraría', cents: rest, tone: 'bg-chart-4' },
    ]
        .filter((segment) => segment.cents > 0)
        .map(({ cents, ...segment }) => ({
            ...segment,
            percent: share(cents, whole),
        }));
}

type ReceiptKind = PortalExpenseLine['receipts'][number];

const KIND_NAMES: Record<ReceiptKind, string> = {
    xml: 'XML',
    pdf: 'PDF',
    photo: 'Foto',
};

/** «XML y PDF», «Foto»: what proves a receipt, in a few words. */
export function receiptsText(receipts: ReceiptKind[]): string {
    if (receipts.length === 0) {
        return 'Sin comprobante';
    }

    const names = receipts.map((kind) => KIND_NAMES[kind]);

    return names.length === 1
        ? (names[0] ?? '')
        : `${names.slice(0, -1).join(', ')} y ${names.at(-1) ?? ''}`;
}

/** The file of a receipt the page can show: its PDF, else its photo; an XML alone is only read as text. */
export function previewOf(receipts: ReceiptKind[]): 'pdf' | 'photo' | null {
    if (receipts.includes('pdf')) {
        return 'pdf';
    }

    return receipts.includes('photo') ? 'photo' : null;
}

/** Where the receipt open is among the rest, and the ones before and after it. */
export function neighbors(
    lines: { id: string }[],
    id: string,
): { index: number; previous: string | null; next: string | null } {
    const index = lines.findIndex((line) => line.id === id);

    if (index === -1) {
        return { index, previous: null, next: null };
    }

    return {
        index,
        previous: lines[index - 1]?.id ?? null,
        next: lines[index + 1]?.id ?? null,
    };
}

/** What the viewer shows: the file chosen when the receipt has it, else its PDF or photo, else its XML; null without any. */
export function shownFile(
    receipts: ReceiptKind[],
    chosen: ReceiptKind | null,
): ReceiptKind | null {
    if (chosen !== null && receipts.includes(chosen)) {
        return chosen;
    }

    return previewOf(receipts) ?? (receipts.includes('xml') ? 'xml' : null);
}

/** «Factura de Fiesta Inn» when the invoice says who issued it, «Factura de Hospedaje» when not, else «Comprobante de …». */
export function viewerTitle(line: ReviewExpenseLine): string {
    if (line.invoice === null || line.invoice === undefined) {
        return `Comprobante de ${line.category}`;
    }

    return `Factura de ${line.invoice.issuer ?? line.category}`;
}
