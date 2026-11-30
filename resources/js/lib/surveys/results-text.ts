import { hidesSmallGroups } from '@/lib/group-minimum';
import type { QuestionType } from '@/lib/survey-definition';
import type { SurveyFinding, SurveyQuestionResult } from '@/types';

/** Where a finding was read: one application (compared with the one before) or a sum (from its first to its last). */
export type FindingScope = 'application' | 'pool';

type BadgeVariant = 'default' | 'secondary' | 'success' | 'warning';

/** A figure that can go below zero, with its sign: the recommendation index. */
export function signed(value: number): string {
    return value > 0 ? `+${value}` : String(value);
}

/** The figure of the main question: an index with its sign, a favorable share with its percent. */
export function mainValueText(
    type: 'recommend' | 'scale' | 'matrix',
    value: number,
): string {
    return type === 'recommend' ? signed(value) : `${value} %`;
}

const IMPACT: Record<SurveyFinding['impact'], string> = {
    high: 'alto',
    medium: 'medio',
    low: 'bajo',
};

export function impactLabel(impact: SurveyFinding['impact']): string {
    return `Impacto ${IMPACT[impact]}`;
}

function quoted(finding: SurveyFinding): string {
    return finding.index
        ? 'el índice de recomendación'
        : `«${finding.subject}»`;
}

function moved(difference: number): string {
    return difference > 0 ? 'subió' : 'bajó';
}

function changeText(
    finding: Extract<SurveyFinding, { type: 'change' }>,
    scope: FindingScope,
): string {
    const { from, to, difference } = finding.numbers;
    const when =
        scope === 'pool'
            ? 'de la primera a la última aplicación'
            : 'contra la aplicación anterior';

    return finding.index
        ? `El índice de recomendación ${moved(difference)} ${Math.abs(difference)} puntos ${when}: de ${signed(from)} a ${signed(to)}.`
        : `«${finding.subject}» ${moved(difference)} de ${from} % a ${to} % ${when}.`;
}

function gapText(finding: Extract<SurveyFinding, { type: 'gap' }>): string {
    const { high, low, difference, highGroup, lowGroup } = finding.numbers;

    return finding.index
        ? `Con ${highGroup} ${quoted(finding)} es ${difference} puntos más alto que con ${lowGroup}: ${signed(high)} contra ${signed(low)}.`
        : `${lowGroup} queda ${difference} puntos abajo de ${highGroup} en ${quoted(finding)}: ${low} % contra ${high} %.`;
}

function distinguishesText(
    finding: Extract<SurveyFinding, { type: 'distinguishes' }>,
): string {
    const { promoters, detractors, difference } = finding.numbers;
    const way = difference > 0 ? 'alto' : 'bajo';

    return `Lo que más separa a quienes recomiendan de quienes no: califican «${finding.subject}» ${Math.abs(difference)} puntos más ${way}: ${promoters} % contra ${detractors} % favorable.`;
}

type FindingCopy = {
    label: string;
    variant: BadgeVariant;
    text: string;
    next: string;
};

/**
 * The sentence of a finding, from fixed templates by kind: its short label, the sentence with its number and the next
 * step. Nothing of it comes written from the server, only the figures and the names of what it speaks of.
 */
export function findingText(
    finding: SurveyFinding,
    scope: FindingScope,
): FindingCopy {
    switch (finding.type) {
        case 'distinguishes':
            return {
                label: 'Lo que distingue',
                variant: 'default',
                text: distinguishesText(finding),
                next: `es lo que más mueve el índice; empieza por «${finding.subject}».`,
            };
        case 'opportunity':
            return {
                label: 'Oportunidad',
                variant: 'warning',
                text: `${quoted(finding)} es lo peor calificado: ${finding.numbers.favorable} % favorable, contra ${finding.numbers.average} % de promedio.`,
                next: 'lee los comentarios sobre este punto y define una acción concreta.',
            };
        case 'gap':
            return {
                label: 'Brecha',
                variant: 'secondary',
                text: gapText(finding),
                next: `averigua qué hace distinto ${finding.numbers.highGroup} y llévalo a ${finding.numbers.lowGroup}.`,
            };
        case 'change':
            return {
                label: 'Cambio',
                variant: 'secondary',
                text: changeText(finding, scope),
                next:
                    finding.numbers.difference > 0
                        ? 'identifica qué cambió para sostenerlo.'
                        : 'lee los comentarios para entender qué cambió.',
            };
        case 'strength':
            return {
                label: 'Fortaleza',
                variant: 'success',
                text: `${quoted(finding)} es lo mejor calificado: ${finding.numbers.favorable} % favorable.`,
                next: 'mantenlo en las próximas aplicaciones.',
            };
    }
}

type FigureKind = 'favorable' | 'index' | 'choice' | 'count';

/** How a type of question is read in a group: its favorable share, its index, its most chosen option or its count. */
function figureKind(type: QuestionType): FigureKind {
    if (type === 'scale' || type === 'matrix') {
        return 'favorable';
    }
    if (type === 'recommend') {
        return 'index';
    }

    return ['single_choice', 'multiple_choice', 'yes_no'].includes(type)
        ? 'choice'
        : 'count';
}

function topOption(result: SurveyQuestionResult): {
    value: string;
    note: string;
} {
    const top = [...(result.options ?? [])].sort(
        (a, b) => b.count - a.count,
    )[0];

    return { value: `${top?.pct ?? 0} %`, note: top?.label ?? '' };
}

/** What one group of a cut shows of a question, by its type: a favorable share, an index or the most chosen option. */
export function groupFigure(
    result: SurveyQuestionResult,
    recommendFloor: number,
): { value: string | null; note: string } {
    switch (figureKind(result.type)) {
        case 'favorable':
            return { value: `${result.favorable ?? 0} %`, note: 'favorable' };
        case 'index':
            return result.recommend === null
                ? {
                      value: null,
                      note: `el índice se calcula desde ${recommendFloor} respuestas`,
                  }
                : { value: signed(result.recommend.score), note: 'índice' };
        case 'choice':
            return topOption(result);
        case 'count':
            return { value: String(result.base ?? 0), note: 'respuestas' };
    }
}

const GROUPS_TITLE: Record<FigureKind, string> = {
    favorable: 'Favorable por',
    index: 'Índice por',
    choice: 'La más elegida, por',
    count: 'Respuestas por',
};

/** The heading of the groups of a question under a cut («Favorable por área»). */
export function groupsTitle(type: QuestionType, cut: string): string {
    return `${GROUPS_TITLE[figureKind(type)]} ${cut}`;
}

/** Under the filter of a sum: what it sums, or what it needs to; a protection only when the sum has a minimum per group. */
export function poolText({
    fields,
    value,
    applications,
    minGroup,
}: {
    fields: number;
    value: string | null;
    applications: number;
    /** The sum's minimum per group; null in an identified survey, which has none. */
    minGroup: number | null;
}): string {
    if (fields === 0) {
        return 'Esta encuesta no tiene campos (Instructor, Curso…): agrégalos en el constructor para sumar sus aplicaciones por valor.';
    }
    if (value === null || applications === 0) {
        return 'Elige un campo y uno de sus valores para sumar las aplicaciones que lo tienen.';
    }
    const summed = `Se ${applications === 1 ? 'suma 1 aplicación' : `suman ${applications} aplicaciones`} con resultados de ${value}.`;
    if (minGroup === null) {
        return `${summed} Se suma en vivo.`;
    }

    return hidesSmallGroups(minGroup)
        ? `${summed} Una pregunta entra a la suma solo de las aplicaciones que, cada una, llegaron a su mínimo: así restar dos sumas nunca descubre un grupo protegido.`
        : `${summed} Cada pregunta suma las aplicaciones que la tienen.`;
}
