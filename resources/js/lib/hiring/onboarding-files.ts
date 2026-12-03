import { describeDate } from '@/lib/calendar-date';
import type {
    BadgeVariant,
    OnboardingDocumentRow,
    OnboardingDocumentStatus,
    OnboardingFileStatus,
    OnboardingFirstDay,
    OnboardingNext,
    OnboardingTab,
} from '@/types';

export const ONBOARDING_TABS: {
    tab: OnboardingTab;
    label: string;
    needsAction?: boolean;
}[] = [
    { tab: 'review', label: 'Por revisar', needsAction: true },
    { tab: 'collecting', label: 'Recolectando' },
    { tab: 'complete', label: 'Completos' },
    { tab: 'all', label: 'Todos' },
    { tab: 'cancelled', label: 'Cancelados' },
];

export const FILE_STATUS: Record<
    OnboardingFileStatus,
    { label: string; variant: BadgeVariant }
> = {
    review: { label: 'Por revisar', variant: 'warning' },
    collecting: { label: 'Recolectando', variant: 'secondary' },
    complete: { label: 'Completo', variant: 'success' },
    cancelled: { label: 'Cancelado', variant: 'outline' },
};

export const DOCUMENT_STATUS: Record<
    OnboardingDocumentStatus,
    { label: string; variant: BadgeVariant }
> = {
    pending: { label: 'Falta', variant: 'outline' },
    uploaded: { label: 'Por revisar', variant: 'warning' },
    accepted: { label: 'Aceptado', variant: 'success' },
    rejected: { label: 'Rechazado', variant: 'destructive' },
};

/**
 * What the review window puts in its middle: a photo is painted; a PDF is framed where the browser reads one inside a
 * page, and opened apart where it does not (phones); anything else (a DOCX CV) can only be downloaded.
 */
export function viewerBody(
    preview: OnboardingDocumentRow['preview'],
    inlinesPdf: boolean,
): 'image' | 'frame' | 'open-apart' | 'download-only' {
    if (preview === 'pdf') {
        return inlinesPdf ? 'frame' : 'open-apart';
    }

    return preview === 'image' ? 'image' : 'download-only';
}

/** The reasons RH picks to send a document back, as the person reads them. */
export const REJECTION_REASONS = [
    { value: 'illegible', label: 'No se lee' },
    { value: 'expired', label: 'Está vencido' },
    { value: 'wrong', label: 'No es el documento que se pide' },
    { value: 'other', label: 'Otro motivo' },
];

/** The query of the list, without what is empty. */
export function onboardingQuery(filters: {
    q: string;
    tab: OnboardingTab;
}): Partial<Record<'q' | 'tab', string>> {
    return {
        ...(filters.tab === 'all' ? {} : { tab: filters.tab }),
        ...(filters.q === '' ? {} : { q: filters.q }),
    };
}

/** The query of the catalog's search, without what is empty. */
export function requirementQuery(filters: {
    q: string;
}): Partial<Record<'q', string>> {
    return filters.q === '' ? {} : { q: filters.q };
}

const NEXT_LEAD: Record<OnboardingNext['kind'], string> = {
    review: 'Por revisar',
    rejected: 'Rechazado',
    missing: 'Faltan',
    none: '',
};

/** «Por revisar: Comprobante de domicilio y Cuenta para nómina», «Faltan: INE, CURP, NSS y 3 más». */
export function nextText(next: OnboardingNext): string {
    if (next.kind === 'none') {
        return 'Documentos completos';
    }

    // As the catalog writes them: lowering the first letter would break «INE» and «CURP».
    const names = next.documents;
    const listed =
        next.more > 0
            ? `${names.join(', ')} y ${next.more} más`
            : names.length > 1
              ? `${names.slice(0, -1).join(', ')} y ${names.at(-1) ?? ''}`
              : (names[0] ?? '');

    return `${NEXT_LEAD[next.kind]}: ${listed}`;
}

/** «6 de 8 documentos». */
export function progressText(done: number, total: number): string {
    return `${done} de ${total} ${total === 1 ? 'documento' : 'documentos'}`;
}

const uploadedAt = new Intl.DateTimeFormat('es-MX', {
    day: 'numeric',
    month: 'short',
    hour: 'numeric',
    minute: '2-digit',
    timeZone: 'America/Mexico_City',
});

/** Why a document went back: RH's reason, and the note when there is one. */
export function rejectionText(
    rejection: NonNullable<OnboardingDocumentRow['rejection']>,
): string {
    return [rejection.reason, rejection.note]
        .filter((part) => part !== null)
        .join(': ');
}

/** When a document was handed in, on the clock of the panel: «27 nov, 12:00». */
export function uploadedText(instant: string): string {
    return uploadedAt.format(new Date(instant));
}

const FIRST_DAY_LEADS = {
    rh: {
        move: 'Cambio de puesto, desde el',
        started: 'Ingresó el',
        coming: 'Ingresa el',
    },
    person: {
        move: 'Cambia de puesto desde el',
        started: 'Entró el',
        coming: 'Entra el',
    },
};

/**
 * The first day of a file in a line, in the tense of the day it is: «Ingresa el…» / «Ingresó el…» for RH, «Entra el…» /
 * «Entró el…» in usted for the person, and a change of position by its name; null without a day.
 */
export function firstDayText(
    day: OnboardingFirstDay,
    audience: 'rh' | 'person',
): string | null {
    const date = day.startsOn === null ? undefined : describeDate(day.startsOn);

    if (date === undefined) {
        return null;
    }

    const leads = FIRST_DAY_LEADS[audience];
    const lead = day.move
        ? leads.move
        : day.started
          ? leads.started
          : leads.coming;

    return `${lead} ${date}`;
}
