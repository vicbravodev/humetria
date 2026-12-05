import DayCorrectionAdded from '@/components/attendance/day-correction-added';
import DayCorrectionAsked from '@/components/attendance/day-correction-asked';
import DayCorrectionHour from '@/components/attendance/day-correction-hour';
import type { SheetRow } from '@/lib/attendance/day-correction';

/** One mark of the day in the sheet: locked while it waits for RH, one that is added, or one of the record. */
export default function DayCorrectionRow({
    row,
    invalid,
    nextDayOffered,
    onChange,
    onRemove,
}: {
    row: SheetRow;
    invalid: boolean;
    nextDayOffered: boolean;
    onChange: (change: Partial<SheetRow>) => void;
    onRemove: () => void;
}) {
    if (row.asked !== null) {
        return <DayCorrectionAsked row={row} />;
    }

    return (
        <li className="flex flex-col gap-2 py-3">
            {row.markId === null && (
                <DayCorrectionAdded
                    row={row}
                    onChange={onChange}
                    onRemove={onRemove}
                />
            )}
            <DayCorrectionHour
                row={row}
                invalid={invalid}
                nextDayOffered={nextDayOffered}
                onChange={onChange}
            />
        </li>
    );
}
