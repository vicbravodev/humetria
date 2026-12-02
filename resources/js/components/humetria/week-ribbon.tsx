import WeekRibbonBar from '@/components/humetria/week-ribbon-bar';
import {
    RIBBON_INITIALS,
    ribbonAway,
    ribbonBars,
    ribbonLabel,
} from '@/lib/attendance/week-ribbon';
import type { RibbonDay } from '@/lib/attendance/week-ribbon';
import { cn } from '@/lib/utils';

/**
 * La cinta de la semana (board A1 of the Asistencia redesign): seven bars, Monday to Sunday, each the hours of a day with
 * its overtime on top; a bar's top is 12 h, and a day beyond it turns its overtime red. Pass `days` as `{ worked, overtime }`
 * in minutes (missing days are empty); a day with `absent: true` and no hours (vacations or a leave) is drawn with a dashed
 * outline, not as a day with no hours. `size` is `sm` for a table row and `md` for a card. It says its hours to a screen
 * reader as one image; the colors are explained by `<WeekRibbonLegend>`.
 */
export default function WeekRibbon({
    days,
    size = 'sm',
    labeled = false,
    tips,
    className,
}: {
    days: readonly RibbonDay[];
    size?: 'sm' | 'md';
    /** The initial of each day under its bar (board P2 and P4, where the ribbon is read on its own). */
    labeled?: boolean;
    /** What each bar says on hover and on focus (`ribbonTips`); with them the ribbon is a group of bars. */
    tips?: readonly string[] | undefined;
    className?: string;
}) {
    const away = ribbonAway(days);

    return (
        <div
            role={tips === undefined ? 'img' : 'group'}
            aria-label={ribbonLabel(days)}
            className={cn('flex items-end gap-1', className)}
        >
            {ribbonBars(days).map((bar, index) => (
                <WeekRibbonBar
                    key={index}
                    bar={bar}
                    away={away[index] === true}
                    size={size}
                    initial={labeled ? RIBBON_INITIALS[index] : undefined}
                    tip={tips?.[index]}
                />
            ))}
        </div>
    );
}
