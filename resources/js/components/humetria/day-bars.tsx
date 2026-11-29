import { miniBars } from '@/lib/chart';

const BOX = { width: 240, height: 48, pad: 4 };

/**
 * Small bars under a KPI (Resumen de Gastos: the last seven days), the last one, today, in full color and the rest light.
 * A drawing only: the card says the figures.
 */
export default function DayBars({ values }: { values: number[] }) {
    const bars = miniBars(values, BOX);

    return (
        <svg
            aria-hidden
            viewBox={`0 0 ${BOX.width} ${BOX.height}`}
            preserveAspectRatio="none"
            className="block h-12 w-full text-chart-1"
        >
            {bars.map((bar, index) => (
                <rect
                    key={index}
                    x={bar.x}
                    y={bar.y}
                    width={bar.width}
                    height={bar.height}
                    rx={2}
                    fill="currentColor"
                    opacity={index === bars.length - 1 ? 1 : 0.35}
                />
            ))}
        </svg>
    );
}
