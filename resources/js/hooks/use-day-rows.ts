import { useState } from 'react';
import { openingRows } from '@/lib/attendance/day-ask';
import type { DayAsk } from '@/lib/attendance/day-ask';
import { addedRow } from '@/lib/attendance/day-correction';
import type { SheetRow } from '@/lib/attendance/day-correction';

export type DayRows = ReturnType<typeof useDayRows>;

/** What the person has in the sheet of a day: its rows and why they ask. */
export function useDayRows(ask: DayAsk) {
    const [rows, setRows] = useState(() => openingRows(ask));
    const [added, setAdded] = useState(1);
    const [reason, setReason] = useState('');

    return {
        rows,
        reason,
        setReason,
        add: () => {
            setAdded(added + 1);
            setRows([...rows, addedRow(rows, `new-${added}`)]);
        },
        change: (key: string, change: Partial<SheetRow>) =>
            setRows((held) =>
                held.map((row) =>
                    row.key === key ? { ...row, ...change } : row,
                ),
            ),
        remove: (key: string) =>
            setRows((held) => held.filter((row) => row.key !== key)),
    };
}
