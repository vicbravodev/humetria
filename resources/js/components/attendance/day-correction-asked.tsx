import { Badge } from '@/components/ui/badge';
import type { SheetRow } from '@/lib/attendance/day-correction';
import { markName } from '@/lib/attendance/next-step';

/** A mark already asked: what the record has and what was asked, locked until RH resolves it. */
export default function DayCorrectionAsked({ row }: { row: SheetRow }) {
    return (
        <li className="flex items-center justify-between gap-3 py-3">
            <span className="flex flex-col text-base">
                {markName(row.type)}
                <span className="text-muted-foreground tabular-nums">
                    {row.registered === null
                        ? `Falta → pide ${row.asked}`
                        : `${row.registered} → pide ${row.asked}`}
                </span>
            </span>
            <Badge variant="warning">Pendiente</Badge>
        </li>
    );
}
