import TrendPoint from '@/components/surveys/results/trend-point';
import { project, trendDomain } from '@/lib/surveys/results-chart';
import { mainValueText } from '@/lib/surveys/results-text';
import type { SurveyResultsPage } from '@/types';

type Trend = NonNullable<SurveyResultsPage['trend']>;

const LEFT = 60;
const RIGHT = 940;
const TOP = 30;
const BOTTOM = 220;

/** The main indicator of each application of a sum as a line, with its goal dashed; a protected one sits apart, hollow. */
export default function TrendChart({ trend }: { trend: Trend }) {
    const values = trend.points.flatMap((point) =>
        point.value === null ? [] : [point.value],
    );
    const domain = trendDomain(trend.type, values, trend.goal);
    const step = (RIGHT - LEFT) / Math.max(1, trend.points.length);
    const x = (index: number) => LEFT + step * (index + 0.5);
    const y = (value: number) => project(value, domain, [BOTTOM, TOP]);
    const shown = trend.points.flatMap((point, index) =>
        point.value === null ? [] : [`${x(index)},${y(point.value)}`],
    );
    const text = (value: number) => mainValueText(trend.type, value);

    return (
        <svg
            viewBox="0 0 1000 260"
            role="img"
            aria-label={trend.points
                .map(
                    (point) =>
                        `${point.name}, ${point.closesOn}: ${point.value === null ? 'protegido' : text(point.value)}`,
                )
                .join('. ')}
            className="h-auto w-full overflow-visible"
        >
            <line
                x1={LEFT}
                y1={y(domain[0])}
                x2={RIGHT}
                y2={y(domain[0])}
                className="stroke-border"
            />
            <text
                x={LEFT - 13}
                y={y(domain[0]) + 4}
                textAnchor="end"
                className="fill-muted-foreground text-[20px] max-lg:hidden"
            >
                {text(domain[0])}
            </text>
            {trend.goal !== null && (
                <g>
                    <line
                        x1={LEFT}
                        y1={y(trend.goal)}
                        x2={RIGHT}
                        y2={y(trend.goal)}
                        strokeDasharray="6 5"
                        className="stroke-muted-foreground"
                    />
                    <text
                        x={RIGHT}
                        y={y(trend.goal) - 9}
                        textAnchor="end"
                        className="fill-muted-foreground text-[20px] max-lg:hidden"
                    >
                        Meta {text(trend.goal)}
                    </text>
                </g>
            )}
            <polyline
                points={shown.join(' ')}
                strokeWidth={2.5}
                className="fill-none stroke-primary"
            />
            {trend.points.map((point, index) => (
                <TrendPoint
                    key={`${point.name}-${index}`}
                    x={x(index)}
                    y={point.value === null ? BOTTOM - 20 : y(point.value)}
                    label={point.value === null ? null : text(point.value)}
                />
            ))}
            {trend.points.map((point, index) => (
                <text
                    key={`${point.name}-${index}-label`}
                    x={x(index)}
                    y={BOTTOM + 26}
                    textAnchor="middle"
                    className="fill-muted-foreground text-[20px] max-lg:hidden"
                >
                    {point.closesOn}
                </text>
            ))}
        </svg>
    );
}
