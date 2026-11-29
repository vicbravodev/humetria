import BarMeter from '@/components/humetria/bar-meter';
import { percentOf } from '@/lib/chart';
import { cn } from '@/lib/utils';
import type { SummaryTheme } from '@/types';

/** The themes of a summary as bars from zero on a scale shared by both lists, each with how many comments mention it. */
export default function ThemeList({
    heading,
    themes,
    max,
    portal = false,
}: {
    heading: string;
    themes: SummaryTheme[];
    /** The most mentions of any theme in the summary: the full bar. */
    max: number;
    /** In the manager's portal, the themes read at 16 px. */
    portal?: boolean;
}) {
    const small = portal ? 'text-base' : 'text-sm';

    return (
        <div className="flex flex-col gap-3">
            <h3 className="text-card-title">{heading}</h3>
            {themes.length === 0 ? (
                <p className={cn('text-muted-foreground', small)}>
                    Ningún tema lo mencionó el mínimo de personas.
                </p>
            ) : (
                <ul className="flex flex-col gap-3">
                    {themes.map((theme, index) => (
                        <li key={theme.theme} className="flex flex-col gap-1.5">
                            <span
                                className={cn(
                                    'flex items-baseline justify-between gap-4',
                                    small,
                                )}
                            >
                                <span className="text-pretty">
                                    {theme.theme}
                                </span>
                                <span className="font-semibold tabular-nums">
                                    {theme.count}
                                </span>
                            </span>
                            <BarMeter
                                percent={percentOf(theme.count, max)}
                                tooltip={`${theme.theme}: ${theme.count} comentarios`}
                                index={index}
                            />
                        </li>
                    ))}
                </ul>
            )}
        </div>
    );
}
