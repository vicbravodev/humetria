import type { OverviewToday } from '@/types';

/** The three figures of «Hoy» (board Resumen): who has not arrived, who came late and yesterday's days left with no end. */
export type TodayKpis = {
    notArrived: {
        value: number;
        note: string;
        arrived: number;
        expected: number;
    };
    late: { value: number; note: string };
    open: { value: number; note: string };
};

/** Against what lateness is read: each person is held to the tolerance of their base center (criterio 4.1). */
function lateNote(tolerance: number | null): string {
    if (tolerance === null) {
        return 'pasaron su hora de entrada, según la tolerancia de cada centro';
    }

    return tolerance === 0
        ? 'pasaron su hora de entrada; la empresa no da tolerancia'
        : `pasaron su hora de entrada más ${tolerance} min de tolerancia`;
}

/** What «Sin llegar» counts against, and whom it leaves out: who has no start time cannot be late. */
function notArrivedNote(today: OverviewToday): string {
    const parts = [
        today.expected === 0
            ? 'Nadie tiene hora de entrada hoy'
            : `de ${today.expected} con hora de entrada hoy · ${today.arrived} ${today.arrived === 1 ? 'ya llegó' : 'ya llegaron'}`,
        today.withoutStart === 0
            ? ''
            : `${today.withoutStart} sin hora de entrada, que no se cuentan aquí`,
    ];

    return parts.filter((part) => part !== '').join(' · ');
}

export function todayKpis(today: OverviewToday): TodayKpis {
    return {
        notArrived: {
            value: today.notArrived,
            note: notArrivedNote(today),
            arrived: today.arrived,
            expected: today.expected,
        },
        late: {
            value: today.late,
            note: lateNote(today.tolerance),
        },
        open: {
            value: today.openYesterday,
            note:
                today.openYesterday === 0
                    ? 'Todas las jornadas de ayer tienen salida.'
                    : 'entraron y no marcaron su salida',
        },
    };
}

/** «Hoy de visita» (criterio 4.2): how many marked today at a center enabled for them; nothing when nobody did. */
export function visitingNote(visiting: number): string | null {
    if (visiting === 0) {
        return null;
    }

    return visiting === 1
        ? 'Hoy de visita: 1 persona marcó en otro centro habilitado para ella; su semana sigue en su centro.'
        : `Hoy de visita: ${visiting} personas marcaron en otro centro habilitado para ellas; su semana sigue en su centro.`;
}
