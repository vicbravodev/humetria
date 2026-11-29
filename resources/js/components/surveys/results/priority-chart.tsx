import PriorityAxes from '@/components/surveys/results/priority-axes';
import { matrixDomain, PLOT, project } from '@/lib/surveys/results-chart';
import type { SurveyPriorityMatrix } from '@/types';

/**
 * The priority matrix as a chart: each item by its favorable share (across) and its weight on the main question (up), the
 * survey's average as the vertical line and the median weight as the horizontal one. «Mejorar primero» is shaded.
 */
export default function PriorityChart({
    matrix,
    weighsOn,
}: {
    matrix: SurveyPriorityMatrix;
    /** What the weight is on: «el índice». */
    weighsOn: string;
}) {
    const { left, right, top, bottom } = PLOT;
    const domain = matrixDomain(matrix.points, matrix.average);
    const x = (favorable: number) =>
        project(favorable, domain.x, [left, right]);
    const y = (weight: number) => project(weight, domain.y, [bottom, top]);
    const middleX = x(matrix.average);
    const middleY = y(matrix.medianWeight);

    return (
        <svg
            viewBox="0 0 640 410"
            role="img"
            aria-labelledby="matriz-titulo matriz-desc"
            className="mx-auto h-auto w-full max-w-[720px] overflow-visible"
        >
            <title id="matriz-titulo">Matriz de prioridades</title>
            <desc id="matriz-desc">
                {matrix.points
                    .map(
                        (point) =>
                            `${point.label}: ${point.favorable} % favorable.`,
                    )
                    .join(' ')}
            </desc>
            <rect
                x={left}
                y={top}
                width={middleX - left}
                height={middleY - top}
                className="fill-accent"
            />
            <rect
                x={left}
                y={top}
                width={right - left}
                height={bottom - top}
                className="fill-none stroke-border"
            />
            <line
                x1={middleX}
                y1={top}
                x2={middleX}
                y2={bottom}
                strokeDasharray="4 4"
                className="stroke-muted-foreground"
            />
            <line
                x1={left}
                y1={middleY}
                x2={right}
                y2={middleY}
                strokeDasharray="4 4"
                className="stroke-border"
            />
            <PriorityAxes
                from={domain.x[0]}
                average={matrix.average}
                middleX={middleX}
                weighsOn={weighsOn}
            />
            {matrix.points.map((point) => {
                const cx = x(point.favorable);
                const cy = y(point.weight);
                const toLeft = cx > (left + right) / 2;

                return (
                    <g key={point.label}>
                        <circle
                            cx={cx}
                            cy={cy}
                            r={7}
                            strokeWidth={2}
                            className={
                                point.quadrant === 'improve_first'
                                    ? 'fill-primary'
                                    : 'fill-card stroke-muted-foreground'
                            }
                        />
                        <text
                            x={toLeft ? cx - 12 : cx + 12}
                            y={cy + 4}
                            textAnchor={toLeft ? 'end' : 'start'}
                            className="fill-foreground text-[17px] max-lg:hidden"
                        >
                            {point.label}
                        </text>
                    </g>
                );
            })}
        </svg>
    );
}
