import { ShieldCheck } from 'lucide-react';
import EmptyState from '@/components/humetria/empty-state';
import {
    Table,
    TableBody,
    TableCaption,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import type { BlockedDay } from '@/types';

/**
 * «Bloqueados»: how many candidates the retention blocked and on which day they are erased, never who (nobody sees them
 * anymore, not even here).
 */
export default function PrivacyBlocked({
    total,
    days,
}: {
    total: number;
    days: BlockedDay[];
}) {
    if (total === 0) {
        return (
            <EmptyState icon={ShieldCheck} title="Nadie bloqueado">
                Cuando el plazo de retención de un candidato termina, queda
                bloqueado aquí hasta que se borra con sus archivos.
            </EmptyState>
        );
    }

    return (
        <section aria-labelledby="blocked" className="flex flex-col gap-3">
            <div className="flex flex-col gap-1">
                <h2 id="blocked" className="text-xl font-semibold">
                    {total === 1
                        ? '1 candidato bloqueado'
                        : `${total} candidatos bloqueados`}
                </h2>
                <p className="max-w-[620px] text-muted-foreground">
                    No aparecen en listas ni búsquedas y nadie puede abrir su
                    CV. Se borran con sus archivos en el día que ves aquí; el
                    borrado queda en la bitácora.
                </p>
            </div>
            <div className="max-w-[620px] overflow-x-auto rounded-[14px] border bg-card">
                <Table>
                    <TableCaption className="sr-only">
                        Candidatos bloqueados por día de borrado
                    </TableCaption>
                    <TableHeader className="bg-muted">
                        <TableRow>
                            <TableHead>Se borran el</TableHead>
                            <TableHead>Candidatos</TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        {days.map((day) => (
                            <TableRow key={day.deletesOn}>
                                <TableCell className="tabular-nums">
                                    {day.deletesOn}
                                </TableCell>
                                <TableCell className="tabular-nums">
                                    {day.count}
                                </TableCell>
                            </TableRow>
                        ))}
                    </TableBody>
                </Table>
            </div>
        </section>
    );
}
