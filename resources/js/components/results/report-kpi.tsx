import type { ReactNode } from 'react';
import KpiCard from '@/components/humetria/kpi-card';
import { useCountUp } from '@/hooks/use-count-up';
import { shareOf } from '@/lib/results';
import { cn } from '@/lib/utils';

/** One figure of the summary (design system: KpiCard): a share, its bar, and the counts behind it. */
export default function ReportKpi({
    caption,
    value,
    of,
    tone,
    delay,
    children,
}: {
    caption: string;
    value: number;
    of: number;
    /** Primary for participation; risk for a share at risk, alarm when the figure itself is written in its tone. */
    tone: 'primary' | 'risk' | 'alarm';
    /** Its place in the row, for the entrance one after another. */
    delay: number;
    children: ReactNode;
}) {
    const share = shareOf(value, of);
    const shown = useCountUp(Math.round(share));

    return (
        <KpiCard
            label={caption}
            className="break-inside-avoid motion-safe:animate-report-rise"
            style={{ animationDelay: `${80 * (delay + 1)}ms` }}
            value={
                <span
                    className={cn(tone === 'alarm' && 'text-risk-muy-alto-fg')}
                >
                    {/* On paper the final figure shows from the start: the count is for the screen only. */}
                    <span className="print:hidden">{shown}&nbsp;%</span>
                    <span className="hidden print:inline">
                        {Math.round(share)}&nbsp;%
                    </span>
                </span>
            }
            meter={
                <div className="h-1.5 overflow-hidden rounded-full bg-border">
                    <div
                        className={cn(
                            'h-full origin-left rounded-full motion-safe:animate-report-grow',
                            tone === 'primary'
                                ? 'bg-primary'
                                : 'bg-risk-muy-alto',
                        )}
                        style={{
                            width: `${share}%`,
                            animationDelay: `${200 + 80 * delay}ms`,
                        }}
                    />
                </div>
            }
            note={children}
        />
    );
}
