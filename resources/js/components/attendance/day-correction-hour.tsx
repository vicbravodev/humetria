import TimePicker from '@/components/humetria/time-picker';
import { Checkbox } from '@/components/ui/checkbox';
import { Label } from '@/components/ui/label';
import { nextDayLabel } from '@/lib/attendance/day-ask';
import type { SheetRow } from '@/lib/attendance/day-correction';
import { markName } from '@/lib/attendance/next-step';

/** The hour of one mark and, when it reads as before the one above, whether it was after midnight. */
export default function DayCorrectionHour({
    row,
    invalid,
    nextDayOffered,
    onChange,
}: {
    row: SheetRow;
    /** Its hour keeps the day out of order: the field points at the why. */
    invalid: boolean;
    nextDayOffered: boolean;
    onChange: (change: Partial<SheetRow>) => void;
}) {
    const id = `correction-time-${row.key}`;

    return (
        <>
            <div className="flex items-center justify-between gap-3">
                <Label htmlFor={id} className="flex flex-col items-start gap-0">
                    <span className="text-base">{markName(row.type)}</span>
                    {row.registered !== null && (
                        <span className="text-base font-normal text-muted-foreground tabular-nums">
                            Registrada {row.registered}
                        </span>
                    )}
                </Label>
                <TimePicker
                    id={id}
                    name={id}
                    voice="usted"
                    prompt={markName(row.type)}
                    required
                    invalid={invalid}
                    describedBy={invalid ? 'correction-day-problem' : undefined}
                    className="w-36 shrink-0"
                    value={row.time}
                    onChange={(time) => onChange({ time })}
                />
            </div>
            {nextDayOffered && (
                <div className="flex min-h-11 items-center gap-3">
                    <Checkbox
                        id={`${id}-next-day`}
                        checked={row.nextDay}
                        onCheckedChange={(checked) =>
                            onChange({ nextDay: checked === true })
                        }
                    />
                    <Label htmlFor={`${id}-next-day`} className="text-base">
                        {nextDayLabel(row.type)}
                    </Label>
                </div>
            )}
        </>
    );
}
