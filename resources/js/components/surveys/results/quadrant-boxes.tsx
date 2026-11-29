import type { SurveyPriorityMatrix, SurveyQuadrant } from '@/types';
import { cn } from '@/lib/utils';

const QUADRANTS: { quadrant: SurveyQuadrant; name: string; hint: string }[] = [
    {
        quadrant: 'improve_first',
        name: 'Mejorar primero',
        hint: 'Pesan mucho y quedan abajo del promedio',
    },
    {
        quadrant: 'maintain',
        name: 'Cuidar',
        hint: 'Pesan mucho y quedan arriba del promedio',
    },
    {
        quadrant: 'watch',
        name: 'Vigilar',
        hint: 'Abajo del promedio, pero pesan poco',
    },
    {
        quadrant: 'secondary',
        name: 'Secundario',
        hint: 'Arriba del promedio y pesan poco',
    },
];

/** The four boxes of the matrix, laid out like its quadrants: above what weighs most, to the right the best rated. */
export default function QuadrantBoxes({
    matrix,
}: {
    matrix: SurveyPriorityMatrix;
}) {
    return (
        <div className="grid grid-cols-1 gap-3 min-[420px]:grid-cols-2">
            {QUADRANTS.map(({ quadrant, name, hint }) => {
                const items = matrix.points
                    .filter((point) => point.quadrant === quadrant)
                    .sort((a, b) => a.favorable - b.favorable);

                return (
                    <div
                        key={quadrant}
                        className={cn(
                            'flex min-w-0 flex-col gap-3 rounded-lg border bg-card p-4',
                            quadrant === 'improve_first' &&
                                'border-primary bg-accent',
                        )}
                    >
                        <div className="flex flex-col gap-0.5">
                            <h3 className="text-card-title">{name}</h3>
                            <p className="text-sm text-muted-foreground">
                                {hint}
                            </p>
                        </div>
                        {items.length === 0 ? (
                            <p className="text-sm text-muted-foreground">
                                Ninguna pregunta
                            </p>
                        ) : (
                            <ul className="flex flex-col gap-1.5">
                                {items.map((item) => (
                                    <li
                                        key={item.label}
                                        className="flex items-baseline justify-between gap-3 text-sm"
                                    >
                                        <span className="min-w-0">
                                            {item.label}
                                        </span>
                                        <span className="font-medium whitespace-nowrap tabular-nums">
                                            {item.favorable} %
                                        </span>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </div>
                );
            })}
        </div>
    );
}
