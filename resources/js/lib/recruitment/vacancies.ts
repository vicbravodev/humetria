import type {
    BadgeVariant,
    RecruitmentStageType,
    VacancyListFilters,
    VacancyQuestion,
    VacancyStatus,
    VacancyTab,
} from '@/types';

export const VACANCY_TABS: { tab: VacancyTab; label: string }[] = [
    { tab: 'open', label: 'Abiertas' },
    { tab: 'draft', label: 'Borradores' },
    { tab: 'closed', label: 'Cerradas' },
];

export const VACANCY_STATUS: Record<
    VacancyStatus,
    { label: string; variant: BadgeVariant }
> = {
    open: { label: 'Abierta', variant: 'default' },
    paused: { label: 'Publicación en pausa', variant: 'warning' },
    draft: { label: 'Borrador', variant: 'secondary' },
    closed: { label: 'Cerrada', variant: 'outline' },
};

/** The six columns of the strip, one per type of stage: two interview stages add up in «Entrevista». */
export const STAGE_COLUMNS: { type: RecruitmentStageType; label: string }[] = [
    { type: 'applied', label: 'Postulados' },
    { type: 'screening', label: 'Filtro' },
    { type: 'interview', label: 'Entrevista' },
    { type: 'assessment', label: 'Evaluación' },
    { type: 'offer', label: 'Oferta' },
    { type: 'hired', label: 'Contratados' },
];

/** «1 de 3 plazas cubiertas». */
export function seatsText(filled: number, total: number): string {
    return `${filled} de ${total} ${total === 1 ? 'plaza cubierta' : 'plazas cubiertas'}`;
}

/** «5 abiertas con 8 plazas por cubrir.» */
export function vacanciesSummary(open: number, seats: number): string {
    if (open === 0) {
        return 'No tienes vacantes abiertas.';
    }

    const vacancies = open === 1 ? '1 abierta' : `${open} abiertas`;
    const toFill = seats === 1 ? '1 plaza' : `${seats} plazas`;

    return `${vacancies} con ${toFill} por cubrir.`;
}

/** The query of the list, without what is empty. */
export function vacancyQuery(
    filters: VacancyListFilters & { tab: VacancyTab },
): Partial<Record<'q' | 'center' | 'tab', string>> {
    return {
        ...(filters.tab === 'open' ? {} : { tab: filters.tab }),
        ...(filters.q === '' ? {} : { q: filters.q }),
        ...(filters.center === null ? {} : { center: filters.center.value }),
    };
}

export const WORK_MODES = [
    { value: 'onsite', label: 'Presencial' },
    { value: 'hybrid', label: 'Híbrida' },
    { value: 'remote', label: 'Remota' },
];

export const EMPLOYMENT_TYPES = [
    { value: 'FULL_TIME', label: 'Tiempo completo' },
    { value: 'PART_TIME', label: 'Medio tiempo' },
    { value: 'TEMPORARY', label: 'Temporal' },
    { value: 'CONTRACTOR', label: 'Por honorarios' },
    { value: 'INTERN', label: 'Prácticas profesionales' },
    { value: 'PER_DIEM', label: 'Por día' },
    { value: 'OTHER', label: 'Otro' },
];

export const SALARY_UNITS = [
    { value: 'MONTH', label: 'al mes' },
    { value: 'DAY', label: 'al día' },
    { value: 'HOUR', label: 'por hora' },
];

export const CONTRACT_TYPES = [
    { value: 'indefinite', label: 'Por tiempo indeterminado' },
    { value: 'fixed_term', label: 'Por tiempo determinado' },
    { value: 'specific_work', label: 'Por obra determinada' },
    { value: 'seasonal', label: 'De temporada' },
    { value: 'initial_training', label: 'De capacitación inicial' },
];

export const AUDIENCES = [
    { value: 'external', label: 'Pública' },
    { value: 'internal', label: 'Solo interna' },
    { value: 'both', label: 'Pública e interna' },
];

export const QUESTION_TYPES: {
    value: VacancyQuestion['type'];
    label: string;
}[] = [
    { value: 'yes_no', label: 'Sí o no' },
    { value: 'choice', label: 'Opción' },
    { value: 'text', label: 'Texto libre' },
    { value: 'file', label: 'Archivo' },
];

/** The answers a question offers: «Sí» and «No», or its options; a text or a file has none. */
export function answersOf(question: VacancyQuestion): {
    value: string;
    label: string;
}[] {
    if (question.type === 'yes_no') {
        return [
            { value: 'yes', label: 'Sí' },
            { value: 'no', label: 'No' },
        ];
    }

    return question.type === 'choice'
        ? question.options.map((option) => ({ value: option, label: option }))
        : [];
}

/** «Sí o no», or «Opción: menos de 1, 1 a 2, 3 a 5». */
export function questionKind(question: VacancyQuestion): string {
    const label =
        QUESTION_TYPES.find((type) => type.value === question.type)?.label ??
        question.type;

    return question.type === 'choice' && question.options.length > 0
        ? `${label}: ${question.options.join(', ')}`
        : label;
}

/** «Eliminatoria si responde «No»»: the answers that do not pass. */
export function knockoutText(question: VacancyQuestion): string | null {
    if (!question.knockout) {
        return null;
    }

    const failing = answersOf(question).filter(
        (answer) => !question.knockoutAnswer.includes(answer.value),
    );

    return failing.length === 0
        ? null
        : `Eliminatoria si responde ${failing.map((answer) => `«${answer.label}»`).join(' o ')}`;
}
