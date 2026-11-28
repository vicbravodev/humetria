import type { ProgramsSummary as Summary } from '@/types';

const STATES: { key: keyof Summary; label: string }[] = [
    { key: 'overdue', label: 'Con acciones vencidas' },
    { key: 'in_progress', label: 'En curso' },
    { key: 'none', label: 'Sin acciones' },
];

/**
 * The Programas by state, at a glance: what is overdue comes first, since it is what RH looks for here. Three figures at
 * most (design system: «Jerarquía por pantalla»), so the finished ones are a line under them; the detail is a click away,
 * in the list below (pantalla NOM035: cards with a figure and what it counts).
 */
export default function ProgramsSummary({ summary }: { summary: Summary }) {
    return (
        <section
            aria-label="Programas por estado"
            className="flex flex-col gap-3"
        >
            <div className="grid gap-4 sm:grid-cols-3">
                {STATES.map(({ key, label }) => (
                    <div
                        key={key}
                        className="flex flex-col justify-between gap-3 card p-6"
                    >
                        <span className="text-sm text-muted-foreground">
                            {label}
                        </span>
                        <span className="text-kpi tabular-nums">
                            {summary[key]}
                        </span>
                    </div>
                ))}
            </div>
            <p className="text-sm text-muted-foreground">
                Terminados: <span className="tabular-nums">{summary.done}</span>
            </p>
        </section>
    );
}
