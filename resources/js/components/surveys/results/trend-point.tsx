/** One application on the trend: its figure above its dot, or, when it is protected, a hollow dot apart that says so. */
export default function TrendPoint({
    x,
    y,
    label,
}: {
    x: number;
    y: number;
    label: string | null;
}) {
    return label === null ? (
        <g>
            <circle
                cx={x}
                cy={y}
                r={7}
                strokeWidth={2}
                strokeDasharray="3 3"
                className="fill-card stroke-muted-foreground"
            />
            <text
                x={x}
                y={y - 16}
                textAnchor="middle"
                className="fill-muted-foreground text-[20px] max-lg:hidden"
            >
                Protegido
            </text>
        </g>
    ) : (
        <g>
            <circle cx={x} cy={y} r={7} className="fill-primary" />
            <text
                x={x}
                y={y - 16}
                textAnchor="middle"
                className="fill-foreground text-[22px] font-semibold max-lg:hidden"
            >
                {label}
            </text>
        </g>
    );
}
