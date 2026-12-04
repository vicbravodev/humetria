import { duration } from '@/lib/attendance/week-text';

const DAYS = [
    { short: 'Lun', name: 'lunes' },
    { short: 'Mar', name: 'martes' },
    { short: 'Mié', name: 'miércoles' },
    { short: 'Jue', name: 'jueves' },
    { short: 'Vie', name: 'viernes' },
    { short: 'Sáb', name: 'sábado' },
    { short: 'Dom', name: 'domingo' },
];

/** «+1 h 10 min al día», «−45 min al día»: how far the average day is from the one agreed. */
export function differenceText(minutes: number): string {
    return `${minutes < 0 ? '−' : '+'}${duration(Math.abs(minutes))} al día`;
}

/** The weekdays, Monday first, each with how many people it expects and what to say of it. */
export function coverageDays(
    coverage: number[],
): { short: string; count: number; tip: string }[] {
    return DAYS.map((day, index) => {
        const count = coverage[index] ?? 0;
        const name = day.name.charAt(0).toUpperCase() + day.name.slice(1);
        const tip =
            count === 0
                ? `${name}: nadie tiene horario ese día.`
                : count === 1
                  ? `${name}: 1 persona con horario ese día. Es la que esperas que marque.`
                  : `${name}: ${count} personas con horario ese día. Son las que esperas que marquen.`;

        return { short: day.short, count, tip };
    });
}

/** «Mañana, martes, esperas a 168.», by the company's calendar (`today` is «Y-m-d»). */
export function tomorrowText(coverage: number[], today: string): string {
    // getUTCDay: 0 Sunday; tomorrow's index Monday first is today's.
    const index = new Date(`${today}T12:00:00Z`).getUTCDay();
    const count = coverage[index] ?? 0;
    const name = DAYS[index]?.name ?? '';

    return count === 0
        ? `Mañana, ${name}, nadie tiene horario.`
        : `Mañana, ${name}, esperas a ${count}.`;
}
