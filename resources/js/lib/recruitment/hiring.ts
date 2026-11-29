import { describeDate } from '@/lib/calendar-date';
import type { BadgeTone } from '@/lib/recruitment/candidate';
import type { HiringRequisitionRow, HiringVacancyRow } from '@/types';

/** The id of the scorecard form of the portal, so the button at the foot of the frame sends it. */
export const EVALUATION_FORM = 'hiring-evaluation-form';

type Tag = { label: string; variant: BadgeTone | 'outline' };

const STATUS: Record<HiringRequisitionRow['status'], Tag> = {
    pending: { label: 'Esperando a RH', variant: 'warning' },
    changes_requested: { label: 'RH le pide un cambio', variant: 'warning' },
    approved: { label: 'Aprobada', variant: 'success' },
    rejected: { label: 'Rechazada', variant: 'secondary' },
    withdrawn: { label: 'Retirada', variant: 'outline' },
};

/** Where a requisition of the boss stands, in usted. */
export function requisitionTag(status: HiringRequisitionRow['status']): Tag {
    return STATUS[status];
}

/** When it was asked for or answered: «La pidió el 24 de noviembre de 2026», «Aprobada el …: ya es vacante». */
export function requisitionLine(
    row: Pick<HiringRequisitionRow, 'status' | 'requestedOn' | 'decidedOn'>,
): string {
    const decided = describeDate(row.decidedOn ?? '') ?? '';

    switch (row.status) {
        case 'approved':
            return `Aprobada el ${decided}: ya es vacante`;
        case 'rejected':
            return `Rechazada el ${decided}`;
        case 'changes_requested':
            return 'Cámbiela y mándela de nuevo';
        case 'withdrawn':
            return 'La retiró';
        default:
            return `La pidió el ${describeDate(row.requestedOn) ?? row.requestedOn}`;
    }
}

/** «7 candidatos · 1 de 3 plazas cubiertas». */
export function vacancyLine(
    row: Pick<HiringVacancyRow, 'candidates' | 'openings' | 'filled'>,
): string {
    const people =
        row.candidates === 0
            ? 'Sin candidatos todavía'
            : `${row.candidates} ${row.candidates === 1 ? 'candidato' : 'candidatos'}`;
    if (row.openings === 0) {
        return people;
    }

    const filled = row.openings === 1 ? 'plaza cubierta' : 'plazas cubiertas';

    return `${people} · ${row.filled} de ${row.openings} ${filled}`;
}
