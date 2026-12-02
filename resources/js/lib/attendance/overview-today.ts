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
            note:
                today.tolerance === 0
                    ? 'pasaron su hora de entrada; la empresa no da tolerancia'
                    : `pasaron su hora de entrada más ${today.tolerance} min de tolerancia`,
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
