import { hidesSmallGroups, NO_GROUP_MINIMUM } from '@/lib/group-minimum';
import type { SurveyMode } from '@/lib/survey-definition';
import type {
    ApplicationStatus,
    EntryChannel,
} from '@/lib/surveys/detail-text';

/** The fixed notices of an open link: anyone can answer twice, and nobody checks the name an identified one takes. */
export function openLinkNotices(
    entry: EntryChannel,
    mode: SurveyMode,
): string[] {
    if (entry !== 'open_link') {
        return [];
    }

    return [
        'Con enlace abierto alguien puede contestar más de una vez.',
        ...(mode === 'identified'
            ? ['Humetria no verifica el nombre que escriben.']
            : []),
    ];
}

export function daysLeft(left: number): string {
    return left === 1 ? '1 día' : `${left} días`;
}

/** What the count of answers is measured against. */
export function answersNote(mode: SurveyMode, expected: number | null): string {
    if (mode === 'identified') {
        return 'Cada respuesta lleva el nombre que escribió la persona.';
    }

    return expected === null
        ? 'No pusiste cuántas personas esperas: solo se cuentan las respuestas.'
        : `Esperadas: las ${expected} personas que pusiste al crear la aplicación.`;
}

/** When the results can be read: an anonymous one only once it closes; an identified one live, also by person. */
export function resultsNote(
    mode: SurveyMode,
    application: {
        status: ApplicationStatus;
        closesText: string;
        minGroup: number;
    },
): { text: string; button: string } {
    const { status, closesText, minGroup } = application;
    if (mode === 'identified') {
        return {
            text: 'Es identificada: los resultados se ven en vivo, también por persona. Abrir la vista por persona queda en la bitácora.',
            button: 'Ver por persona',
        };
    }

    return {
        text:
            status === 'closed'
                ? `Ya cerró: sus resultados se leen por pregunta${hidesSmallGroups(minGroup) ? `, con grupos de ${minGroup} o más` : ''}.`
                : `Es anónima: los resultados se abren cuando la aplicación cierra, el ${closesText}.`,
        button: 'Ver resultados',
    };
}

/** What the mode keeps of each answer, and the minimum per group the application froze (or that there is none). */
export function privacyNote(
    mode: SurveyMode,
    entry: EntryChannel,
    minGroup: number,
): { title: string; text: string } {
    if (mode === 'identified') {
        return {
            title: 'Identificada',
            text: 'Quien contesta lee antes de empezar que su nombre va con sus respuestas y que RH puede verlas.',
        };
    }

    const kept =
        entry === 'roster'
            ? 'La invitación solo registra si la persona ya contestó; la respuesta no lleva liga a ella.'
            : 'No se guarda el nombre ni la hora de cada respuesta.';
    const minimum = hidesSmallGroups(minGroup)
        ? `Un grupo con menos de ${minGroup} respuestas no se muestra.`
        : NO_GROUP_MINIMUM;

    return { title: 'Anónima', text: `${kept} ${minimum}` };
}

/** What RH reads of the participation of a roster: never who answered, when it is anonymous. */
export function rosterNote(mode: SurveyMode): string {
    const reminder =
        'El recordatorio sale por correo solo a quien no ha contestado.';

    return mode === 'anonymous'
        ? `RH ve cuántas personas contestaron, nunca quiénes. ${reminder}`
        : reminder;
}

/** The day after a date (Y-m-d), counted on the calendar alone: no time zone moves it. */
export function nextDay(day: string): string {
    const date = new Date(`${day}T00:00:00Z`);
    date.setUTCDate(date.getUTCDate() + 1);

    return date.toISOString().slice(0, 10);
}

/** Under a card of «Abiertas ahora»: when it closes and, by roster, who is still missing; anonymous results wait for it. */
export function openNowNote(card: {
    mode: SurveyMode;
    entry: EntryChannel;
    answered: number;
    invited: number | null;
    closesText: string;
}): string {
    const closes = `Cierra el ${card.closesText}.`;

    if (card.entry === 'roster' && card.invited !== null) {
        const missing = card.invited - card.answered;
        const left =
            missing <= 0
                ? 'Ya contestaron todas.'
                : missing === 1
                  ? 'Falta 1 persona.'
                  : `Faltan ${missing} personas.`;

        return `${closes} ${left}`;
    }

    return card.mode === 'anonymous'
        ? `${closes} Los resultados se abren al cerrarla.`
        : closes;
}

/** How an application reaches people, beside its title: by roster, how many were invited once it launched. */
export function entryFact(
    entry: EntryChannel,
    status: ApplicationStatus,
    invited: number | null,
): string {
    if (entry === 'open_link') {
        return 'Enlace abierto';
    }

    return status === 'draft' || invited === null
        ? 'Por plantilla'
        : `Por plantilla · ${invited} ${invited === 1 ? 'persona' : 'personas'}`;
}

/** The days of an application beside its title: «Del 3 al 5 de diciembre», or «El 3 de diciembre» for one day. */
export function datesFact(dates: string): string {
    return dates.includes(' al ') ? `Del ${dates}` : `El ${dates}`;
}
