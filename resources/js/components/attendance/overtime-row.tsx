import InternalCapBadge from '@/components/attendance/internal-cap-badge';
import ChooseBox from '@/components/humetria/choose-box';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { TableCell, TableRow } from '@/components/ui/table';
import { overtimeBadge, overtimeDay } from '@/lib/attendance/overtime';
import { duration } from '@/lib/attendance/week-text';
import type { OvertimeChoice } from '@/components/attendance/overtime-dialog';
import type { OvertimeDayRow } from '@/types';

/** What whoever decides can do with a row: choose it (Pendientes only) and open the reason of a verdict. */
export type OvertimeRowActions = {
    chosen: boolean | null;
    onChoose: (checked: boolean) => void;
    onDecide: (verdict: OvertimeChoice['verdict']) => void;
};

/**
 * A day with overtime (board HorasExtra): who and their center, the day, the time and whether its week went past the
 * internal cap, its state and, once decided, the reason and who decided. A decided day offers only the other verdict.
 */
export default function OvertimeRow({
    day,
    actions,
}: {
    day: OvertimeDayRow;
    actions: OvertimeRowActions | null;
}) {
    const badge = overtimeBadge(day.status);

    return (
        <TableRow>
            {actions !== null && actions.chosen !== null && (
                <TableCell className="w-11 pl-4">
                    <ChooseBox
                        checked={actions.chosen}
                        onChange={actions.onChoose}
                        name={`Elegir a ${day.name}`}
                    />
                </TableCell>
            )}
            <TableCell className="whitespace-normal max-md:w-full">
                <div className="flex flex-col">
                    <span className="font-medium">{day.name}</span>
                    {day.center !== null && (
                        <span className="text-caption text-muted-foreground">
                            {day.center}
                        </span>
                    )}
                </div>
            </TableCell>
            <TableCell className="ph-mask">{overtimeDay(day.date)}</TableCell>
            <TableCell className="tabular-nums">
                <div className="flex flex-col items-start gap-1">
                    <span className="ph-mask">{duration(day.minutes)}</span>
                    <InternalCapBadge hours={day.overInternalCap} />
                </div>
            </TableCell>
            <TableCell className="whitespace-normal">
                <div className="flex flex-col items-start gap-1">
                    <Badge variant={badge.variant}>{badge.label}</Badge>
                    {day.reason !== null && (
                        <span className="text-caption text-pretty">
                            {day.reason}
                        </span>
                    )}
                    {day.decidedBy !== null && (
                        <span className="text-caption text-muted-foreground">
                            Por {day.decidedBy}
                        </span>
                    )}
                </div>
            </TableCell>
            {actions !== null && (
                <TableCell className="md:text-right">
                    <div className="flex flex-nowrap gap-2 md:justify-end">
                        {day.status !== 'authorized' && (
                            <Button
                                variant="outline"
                                size="sm"
                                onClick={() => actions.onDecide('authorized')}
                            >
                                Autorizar
                            </Button>
                        )}
                        {day.status !== 'not_authorized' && (
                            <Button
                                variant="ghost"
                                size="sm"
                                onClick={() =>
                                    actions.onDecide('not_authorized')
                                }
                            >
                                No autorizar
                            </Button>
                        )}
                    </div>
                </TableCell>
            )}
        </TableRow>
    );
}
