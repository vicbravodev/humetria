import type { ReactNode } from 'react';
import StackedTable from '@/components/humetria/stacked-table';
import {
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { markName } from '@/lib/attendance/next-step';
import {
    markEvidence,
    markMeters,
    markState,
    markVisit,
} from '@/lib/attendance/person';
import { cn } from '@/lib/utils';
import type { PersonMark } from '@/types';

/**
 * The marks of a day, one per row (design system, MarkEvidenceTable): its time and which mark (and a start that returned to work,
 * with why to whoever manages the registro, criterio 5.2), whether it read the code, where it
 * was against the zones (and the center, on a visit), the key that signed it and where it stands. Whoever manages the registro also reads the zone's
 * name and the meters, and `action` beside a mark (its map). On a phone each row is a card.
 */
export default function MarkEvidenceTable({
    marks,
    action,
}: {
    marks: readonly PersonMark[];
    action?: ((mark: PersonMark) => ReactNode) | undefined;
}) {
    return (
        <StackedTable className="bg-card [&_td]:whitespace-normal [&_th]:whitespace-normal">
            <TableHeader className="bg-muted">
                <TableRow>
                    <TableHead>Marca</TableHead>
                    <TableHead>Código QR</TableHead>
                    <TableHead>Ubicación</TableHead>
                    <TableHead>Llave</TableHead>
                    <TableHead>Estado</TableHead>
                </TableRow>
            </TableHeader>
            <TableBody>
                {marks.map((mark) => {
                    const evidence = markEvidence(mark);
                    const meters = markMeters(mark);
                    const state = markState(mark);
                    const visit = markVisit(mark);

                    return (
                        <TableRow key={mark.id}>
                            <TableCell className="max-md:w-full">
                                <span className="font-semibold tabular-nums">
                                    {mark.time}
                                    {mark.nextDay ? ' (día siguiente)' : ''}
                                </span>
                                <span className="block text-caption text-muted-foreground max-md:inline">
                                    <span className="md:hidden"> · </span>
                                    {markName(mark.type)}
                                </span>
                                {mark.returned === true && (
                                    <span className="block text-caption font-medium">
                                        Regresó a trabajar
                                    </span>
                                )}
                                {typeof mark.returnReason === 'string' && (
                                    <span className="ph-mask block text-caption text-muted-foreground">
                                        Motivo: {mark.returnReason}
                                    </span>
                                )}
                            </TableCell>
                            <TableCell
                                className={cn(
                                    mark.qr === 'without' &&
                                        'text-warning-foreground',
                                )}
                            >
                                {evidence.qr}
                            </TableCell>
                            <TableCell className="whitespace-normal">
                                {visit !== null && (
                                    <span className="block font-medium">
                                        {visit}
                                    </span>
                                )}
                                <span
                                    className={cn(
                                        'block',
                                        mark.location === 'out_of_zone' &&
                                            'text-warning-foreground',
                                    )}
                                >
                                    {evidence.place}
                                </span>
                                {meters !== null && (
                                    <span className="block text-caption text-muted-foreground tabular-nums">
                                        {meters}
                                    </span>
                                )}
                                {action?.(mark)}
                            </TableCell>
                            <TableCell>{evidence.key}</TableCell>
                            <TableCell
                                className={cn(
                                    'whitespace-normal max-md:w-full',
                                    state.warn && 'text-warning-foreground',
                                )}
                            >
                                {state.text}
                            </TableCell>
                        </TableRow>
                    );
                })}
            </TableBody>
        </StackedTable>
    );
}
