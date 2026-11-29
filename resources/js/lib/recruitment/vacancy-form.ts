import type { VacancyEditing } from '@/types';

/** A new vacancy as the editor fills its fields: the values it starts with. */
export const BLANK_VACANCY: VacancyEditing = {
    id: '',
    title: '',
    slug: '',
    status: 'draft',
    locked: false,
    jobGrade: null,
    workCenter: null,
    area: null,
    workMode: 'onsite',
    employmentType: 'FULL_TIME',
    openingsCount: 1,
    salaryMin: null,
    salaryMax: null,
    salaryUnit: 'MONTH',
    description: null,
    audience: 'external',
    aiEnabled: false,
    hiringManagerEmployeeId: null,
    interviewers: [],
    schedule: null,
    contractType: null,
    probationDays: null,
    dailyTasks: [],
    benefits: [],
    reportsTo: null,
    teamSize: null,
    extraSteps: [],
};

/** What a field starts with: an empty one for nothing. */
export function initialText(value: string | number | null): string {
    return value === null ? '' : String(value);
}

/** `aria-invalid` of a field with an error, or nothing. */
export function invalid(
    errors: Partial<Record<string, string>>,
    key: string,
): true | undefined {
    return errors[key] === undefined ? undefined : true;
}

/** The option of a list with that value, or nothing. */
export function optionOf<O extends { value: string }>(
    list: O[],
    value: string | null,
): O | undefined {
    return list.find((option) => option.value === value);
}

/** What the tabulator pays a grade a day, as the editor offers it. */
export type TabulatorSuggestion = { dailySalary: number; grade: string };

/** The tabulator's figure a chosen grade option brings, when the company has Compensación and the grade a salary. */
export function suggestionOf(option: {
    value: string;
    label: string;
}): TabulatorSuggestion | null {
    return 'dailySalary' in option && typeof option.dailySalary === 'number'
        ? { dailySalary: option.dailySalary, grade: option.label }
        : null;
}

/** The saved vacancy the AI may read (it reads what is saved): only where the company and the vacancy use it. */
export function aiVacancyId(
    vacancy: VacancyEditing | null,
    aiAvailable: boolean,
): string | null {
    return vacancy !== null && aiAvailable && vacancy.aiEnabled
        ? vacancy.id
        : null;
}

type Audience = 'external' | 'internal' | 'both';

const AUDIENCE_LABELS: Record<Audience, string> = {
    external: 'Pública',
    internal: 'Solo interna',
    both: 'Pública e interna',
};

function isAudience(value: string): value is Audience {
    return value === 'external' || value === 'internal' || value === 'both';
}

/** «3 criterios», «1 pregunta», or what it says with none. */
function counted(
    count: number,
    words: { one: string; many: string; none: string },
) {
    if (count === 0) {
        return words.none;
    }

    return `${count} ${count === 1 ? words.one : words.many}`;
}

/**
 * How each section of the editor stands as it was saved, for its index: «Falta salario», «3 criterios», «Sin jefe»,
 * «Listo». What is typed and not saved yet does not count.
 */
export function savedSections(
    vacancy: VacancyEditing,
    counts: {
        criteria: number;
        questions: number;
        /** The interview stages and how many of their kits have questions; none without interview stages. */
        kits?: { stages: number; ready: number };
    },
): Record<string, string> {
    const kits = counts.kits ?? { stages: 0, ready: 0 };
    const audience = isAudience(vacancy.audience)
        ? AUDIENCE_LABELS[vacancy.audience]
        : undefined;

    return {
        ...(audience === undefined ? {} : { 'vacancy-publication': audience }),
        ...(kits.stages === 0
            ? {}
            : {
                  'vacancy-kits':
                      kits.ready === 0
                          ? 'Sin preguntas'
                          : `${kits.ready} de ${kits.stages} con preguntas`,
              }),
        'vacancy-job':
            vacancy.title.trim() === '' ? 'Falta el puesto' : 'Listo',
        'vacancy-salary':
            vacancy.salaryMin === null ? 'Falta salario' : 'Listo',
        'vacancy-profile': counted(counts.criteria, {
            one: 'criterio',
            many: 'criterios',
            none: 'Sin criterios',
        }),
        'vacancy-questions': counted(counts.questions, {
            one: 'pregunta',
            many: 'preguntas',
            none: 'Sin preguntas',
        }),
        'vacancy-team':
            vacancy.hiringManagerEmployeeId === null ? 'Sin jefe' : 'Listo',
    };
}
