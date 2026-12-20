import { joinNames, plural } from '@/lib/attendance/setup-step';
import type { SetupStep } from '@/lib/attendance/setup-step';
import { describeDate } from '@/lib/calendar-date';
import type { AttendanceSetup } from '@/types';

/** «quedan 136 días», «queda 1 día». */
const daysLeftText = (days: number): string =>
    plural(days, 'queda 1 día', `quedan ${days} días`);

/** «Antes del 1 de mayo de 2027 · quedan 136 días»; once the day arrives, that it is already asked for. */
function dueText(due: string, daysToDue: number): string {
    const date = describeDate(due) ?? due;

    return daysToDue === 0
        ? `Obligatoria desde el ${date}`
        : `Antes del ${date} · ${daysLeftText(daysToDue)}`;
}

/** The CURP of each person (Disposición Cuarta, fr. III), with the date the company's size puts on it. */
export function identityStep(setup: AttendanceSetup): SetupStep {
    const { done, total, pending, due, daysToDue } = setup.identity;
    const left = total - done;
    const more = left - pending.length;
    const names =
        more > 0 ? `${pending.join(', ')} y ${more} más` : joinNames(pending);

    return {
        key: 'identity',
        title: 'CURP de las personas',
        done,
        total,
        complete: left === 0,
        text:
            left === 0
                ? 'Todas las personas tienen CURP.'
                : `${done} de ${total} personas tienen CURP. ${plural(left, 'Falta', 'Faltan')} ${names}. Se captura en el expediente de cada una o en la carga por CSV.`,
        action: left === 0 ? null : 'Capturar CURP',
        due:
            left === 0 || due === null || daysToDue === null
                ? null
                : dueText(due, daysToDue),
        target: { page: 'employees' },
    };
}

/**
 * The warning above the steps while people lack a CURP and the company has a date for it: the date, set apart, and the
 * rest of the sentence that follows «Desde el». Nothing once everyone has one, or for a company with no date.
 */
export function curpNotice(
    setup: AttendanceSetup,
): { date: string; text: string } | null {
    const { done, total, due, daysToDue } = setup.identity;
    const left = total - done;

    if (left === 0 || due === null || daysToDue === null) {
        return null;
    }

    const lack = plural(
        left,
        'A 1 persona le falta',
        `A ${left} personas les falta`,
    );

    return {
        date: describeDate(due) ?? due,
        text: `el registro que entregas a la autoridad debe nombrar a cada persona con su CURP. ${daysToDue === 0 ? `${lack}.` : `${lack}: ${daysLeftText(daysToDue)}.`}`,
    };
}
