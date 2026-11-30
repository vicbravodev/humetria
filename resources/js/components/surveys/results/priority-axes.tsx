import { PLOT, PLOT_INSET } from '@/lib/surveys/results-chart';

/** The frame of the priority matrix: its quadrants' names, the average and the ends of the favorable axis, and the titles. */
export default function PriorityAxes({
    from,
    average,
    middleX,
    weighsOn,
}: {
    /** Where the favorable axis starts. */
    from: number;
    average: number;
    middleX: number;
    weighsOn: string;
}) {
    const { left, right, top, bottom } = PLOT;
    const middleY = (top + bottom) / 2;

    return (
        <>
            <g className="text-lead font-semibold max-lg:hidden">
                <text
                    x={left + 12}
                    y={top + 22}
                    className="fill-primary max-lg:hidden"
                >
                    Mejorar primero
                </text>
                <text
                    x={right - 12}
                    y={top + 22}
                    textAnchor="end"
                    className="fill-muted-foreground max-lg:hidden"
                >
                    Cuidar
                </text>
                <text
                    x={left + 12}
                    y={bottom - 12}
                    className="fill-muted-foreground max-lg:hidden"
                >
                    Vigilar
                </text>
                <text
                    x={right - 12}
                    y={bottom - 12}
                    textAnchor="end"
                    className="fill-muted-foreground max-lg:hidden"
                >
                    Secundario
                </text>
            </g>
            <g className="fill-muted-foreground text-base max-lg:hidden">
                <text x={left + PLOT_INSET.x} y={bottom + 22}>
                    {from} %
                </text>
                <text x={middleX} y={bottom + 22} textAnchor="middle">
                    Promedio de la encuesta: {average} %
                </text>
                <text x={right - PLOT_INSET.x} y={bottom + 22} textAnchor="end">
                    100 %
                </text>
                <text
                    x={(left + right) / 2}
                    y={bottom + 44}
                    textAnchor="middle"
                >
                    Desempeño: % favorable
                </text>
                <text
                    x={20}
                    y={middleY}
                    textAnchor="middle"
                    transform={`rotate(-90 20 ${middleY})`}
                >
                    Peso en {weighsOn}
                </text>
            </g>
        </>
    );
}
