import type { SurveyQuadrant } from '@/types';

/** One item of «Qué atender primero»: its dot (filled when it is to improve first) and its name beside it, from 1,024 px. */
export default function PriorityPoint({
    cx,
    cy,
    quadrant,
    label: { x, y, anchor, text },
}: {
    cx: number;
    cy: number;
    quadrant: SurveyQuadrant;
    label: { x: number; y: number; anchor: 'start' | 'end'; text: string };
}) {
    return (
        <g>
            <circle
                cx={cx}
                cy={cy}
                r={7}
                strokeWidth={2}
                className={
                    quadrant === 'improve_first'
                        ? 'fill-primary'
                        : 'fill-card stroke-muted-foreground'
                }
            />
            <text
                x={x}
                y={y}
                textAnchor={anchor}
                className="fill-foreground text-lead max-lg:hidden"
            >
                {text}
            </text>
        </g>
    );
}
