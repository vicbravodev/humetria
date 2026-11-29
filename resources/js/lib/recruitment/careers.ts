import type { CareersContent, CareersValueIcon } from '@/types';

/** The lists of the careers page that HR edits one item at a time. */
export type CareersListName =
    | 'facts'
    | 'values'
    | 'benefits'
    | 'steps'
    | 'testimonials';

/** One field of an item, as its sheet asks for it. */
export type CareersField = {
    key: string;
    label: string;
    max: number;
    kind: 'text' | 'textarea' | 'icon' | 'consent';
    optional?: boolean;
};

/** An item as its sheet edits it: every value a string, consent as '1' or '0'. */
export type CareersItem = Record<string, string>;

type ListSpec = {
    max: number;
    /** At least this many: the process always has a step. */
    min: number;
    fields: CareersField[];
    /** The item is its one field (a benefit is just its text). */
    scalar: boolean;
};

/** The limits are those of CareersPageRequest. */
export const CAREERS_LISTS: Record<CareersListName, ListSpec> = {
    facts: {
        max: 3,
        min: 0,
        scalar: false,
        fields: [
            { key: 'value', label: 'Dato', max: 20, kind: 'text' },
            { key: 'label', label: 'Qué dice', max: 60, kind: 'text' },
        ],
    },
    values: {
        max: 4,
        min: 0,
        scalar: false,
        fields: [
            { key: 'icon', label: 'Ícono', max: 0, kind: 'icon' },
            { key: 'title', label: 'Título', max: 60, kind: 'text' },
            { key: 'text', label: 'Texto', max: 300, kind: 'textarea' },
        ],
    },
    benefits: {
        max: 12,
        min: 0,
        scalar: true,
        fields: [{ key: 'text', label: 'Prestación', max: 80, kind: 'text' }],
    },
    steps: {
        max: 6,
        min: 1,
        scalar: false,
        fields: [
            { key: 'title', label: 'Paso', max: 60, kind: 'text' },
            {
                key: 'text',
                label: 'Qué pasa',
                max: 160,
                kind: 'textarea',
                optional: true,
            },
            { key: 'time', label: 'Cuánto tarda', max: 40, kind: 'text' },
        ],
    },
    testimonials: {
        max: 3,
        min: 0,
        scalar: false,
        fields: [
            { key: 'text', label: 'Lo que dice', max: 400, kind: 'textarea' },
            { key: 'name', label: 'Nombre', max: 80, kind: 'text' },
            { key: 'role', label: 'Puesto', max: 80, kind: 'text' },
            {
                key: 'tenure',
                label: 'Antigüedad',
                max: 40,
                kind: 'text',
                optional: true,
            },
            { key: 'consent', label: 'Permiso', max: 0, kind: 'consent' },
        ],
    },
};

/** The icons a value may carry, with what each one means. */
export const VALUE_ICONS: { value: CareersValueIcon; label: string }[] = [
    { value: 'shield', label: 'Seguridad' },
    { value: 'growth', label: 'Crecimiento' },
    { value: 'time', label: 'Tiempo' },
    { value: 'care', label: 'Cuidado' },
    { value: 'team', label: 'Equipo' },
    { value: 'learning', label: 'Aprendizaje' },
    { value: 'fairness', label: 'Trato justo' },
    { value: 'ideas', label: 'Ideas' },
];

/** The items of a list as their sheet edits them. */
export function careersItems(
    content: CareersContent,
    list: CareersListName,
): CareersItem[] {
    switch (list) {
        case 'facts':
            return content.facts.map((fact) => ({ ...fact }));
        case 'values':
            return content.values.map((value) => ({ ...value }));
        case 'benefits':
            return content.benefits.map((text) => ({ text }));
        case 'steps':
            return content.steps.map((step) => ({
                ...step,
                text: step.text ?? '',
            }));
        case 'testimonials':
            return content.testimonials.map(({ consentAt, ...rest }) => ({
                ...rest,
                tenure: rest.tenure ?? '',
                consent: consentAt === null ? '0' : '1',
            }));
    }
}

/** The name a field of an item goes under: `values[1][title]`, or `benefits[1]` for a list of texts. */
export function fieldName(
    list: CareersListName,
    index: number,
    key: string,
): string {
    return CAREERS_LISTS[list].scalar
        ? `${list}[${index}]`
        : `${list}[${index}][${key}]`;
}

/** The other items, as hidden fields: a sheet edits one item and sends the whole list. */
export function hiddenFields(
    list: CareersListName,
    items: CareersItem[],
    editing: number,
): { name: string; value: string }[] {
    return items.flatMap((item, index) =>
        index === editing
            ? []
            : Object.entries(item).map(([key, value]) => ({
                  name: fieldName(list, index, key),
                  value,
              })),
    );
}

/** What «Quitar» sends: the list without that item. */
export function withoutItem(
    list: CareersListName,
    items: CareersItem[],
    index: number,
): Record<string, (string | CareersItem)[]> {
    const kept = items.filter((_, at) => at !== index);

    return {
        [list]: CAREERS_LISTS[list].scalar
            ? kept.map((item) => item['text'] ?? '')
            : kept,
    };
}

/** How an item reads in its list. */
export function itemSummary(list: CareersListName, item: CareersItem): string {
    const part = (key: string) => item[key] ?? '';

    switch (list) {
        case 'facts':
            return `${part('value')} ${part('label')}`;
        case 'steps':
            return `${part('title')} · ${part('time')}`;
        case 'testimonials':
            return `${part('name')}, ${part('role')}`;
        default:
            return part(list === 'values' ? 'title' : 'text');
    }
}

/** «3 de 7 secciones con contenido». */
export function sectionsText(sections: number, total: number): string {
    return `${sections} de ${total} ${total === 1 ? 'sección' : 'secciones'} con contenido`;
}

/**
 * The facts under the job board's title: the ones the company wrote, or else what a person looks for there, how many
 * vacancies are open and in how many centers (its name when it is one).
 */
export function heroFacts(
    facts: { value: string; label: string }[],
    openCount: number,
    centers: { value: string; label: string }[],
): { value: string; label: string }[] {
    if (facts.length > 0 || openCount === 0) {
        return facts;
    }

    const [only] = centers;

    return [
        {
            value: String(openCount),
            label: openCount === 1 ? 'vacante abierta' : 'vacantes abiertas',
        },
        ...(centers.length === 0
            ? []
            : [
                  centers.length === 1 && only !== undefined
                      ? { value: only.label, label: 'centro de trabajo' }
                      : {
                            value: String(centers.length),
                            label: 'centros de trabajo',
                        },
              ]),
    ];
}
