import { hidesSmallGroups } from '@/lib/group-minimum';
import type { SurveyMode } from '@/lib/survey-definition';

/** How the panel names the mode of a survey. */
export function modeLabel(mode: SurveyMode): string {
    return mode === 'anonymous' ? 'Anónima' : 'Identificada';
}

/** The latest version of a survey: «Versión 3 · Borrador» while it is still edited. */
export function versionLabel(number: number, draft: boolean): string {
    return draft ? `Versión ${number} · Borrador` : `Versión ${number}`;
}

function plural(count: number, one: string, many: string): string {
    return `${count} ${count === 1 ? one : many}`;
}

export function applicationsCount(count: number): string {
    return plural(count, 'aplicación', 'aplicaciones');
}

/** Which applications of a survey are taking answers or waiting for their day. */
export function applicationsNote(counts: {
    applications: number;
    open: number;
    scheduled: number;
}): string {
    if (counts.applications === 0) {
        return 'Sin aplicaciones';
    }
    const parts = [
        counts.open > 0 ? plural(counts.open, 'abierta', 'abiertas') : null,
        counts.scheduled > 0
            ? plural(counts.scheduled, 'programada', 'programadas')
            : null,
    ].filter((part) => part !== null);

    return parts.length === 0 ? 'Ninguna abierta' : parts.join(', ');
}

/** Who made a survey, from the eyes of the person reading the list: its column, the note under it and the phone line. */
export function ownerLine(row: {
    owner: string | null;
    mine: boolean;
    sharedWithMe: boolean;
    shares: number;
}): { owner: string; note: string; short: string } {
    if (row.mine) {
        return {
            owner: 'Tú',
            note:
                row.shares > 0
                    ? `Compartida con ${row.shares}`
                    : 'Sin compartir',
            short: 'creada por ti',
        };
    }
    if (row.owner === null) {
        return {
            owner: 'Sin creador',
            note: 'Quien la creó ya no está en la empresa',
            short: 'sin creador',
        };
    }

    return {
        owner: row.owner,
        note: row.sharedWithMe ? 'Te la compartió' : '',
        short: `de ${row.owner}`,
    };
}

/** The fact under the title of the list: the minimum per group of an anonymous survey, or that there is none. */
export function anonymousMinimumFact(minimum: number): string {
    return hidesSmallGroups(minimum)
        ? `En las anónimas, cada grupo con ${minimum} respuestas o más`
        : 'En las anónimas no hay mínimo por grupo';
}

/** The address of the list as the server reads it: only what differs from all of them, unsearched. */
export function surveyListQuery(filters: {
    q: string;
    tab: string;
}): Partial<Record<'q' | 'tab', string>> {
    const q = filters.q.trim();

    return {
        ...(q === '' ? {} : { q }),
        ...(filters.tab === 'all' ? {} : { tab: filters.tab }),
    };
}

/** What an empty tab of the list says: that nothing matched the search, or what fills the tab and how. */
export function emptyTabText(filters: { q: string; tab: string }): string {
    const q = filters.q.trim();
    if (q !== '') {
        return `Ninguna encuesta coincide con «${q}».`;
    }
    if (filters.tab === 'shared') {
        return 'Nadie ha compartido una encuesta contigo. Cuando alguien lo haga, aparecerá aquí.';
    }
    const start = 'Empieza con «Nueva encuesta» o con una plantilla.';

    return filters.tab === 'mine'
        ? `Aún no creas una encuesta. ${start}`
        : `Aún no hay encuestas. ${start}`;
}
