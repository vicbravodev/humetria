import CountingFigure from '@/components/humetria/counting-figure';
import { figureText } from '@/lib/compensation/report';
import type { SummaryFigure } from '@/lib/compensation/report';
import { growDelay } from '@/lib/chart';
import { cn } from '@/lib/utils';

/** One anchor of the summary: it counts up once as the report opens; the first, the cost of the first year, leads in the accent. */
export default function ReportFigure({
    figure,
    index,
}: {
    figure: SummaryFigure;
    index: number;
}) {
    const lead = index === 0;

    return (
        <div
            className={cn(
                'flex break-inside-avoid flex-col gap-1.5 bg-card p-5 motion-safe:animate-report-rise',
                growDelay(index),
            )}
        >
            <dt className="text-caption font-semibold caps text-muted-foreground">
                {figure.caption}
            </dt>
            <dd
                className={cn(
                    'text-3xl leading-9 font-semibold tracking-[-0.015em] tabular-nums',
                    lead && 'text-primary',
                )}
            >
                <CountingFigure
                    value={figure.value}
                    text={figureText(figure.unit, figure.value)}
                    format={(value) => figureText(figure.unit, value)}
                />
            </dd>
            <dd className="text-sm text-muted-foreground">{figure.note}</dd>
        </div>
    );
}
