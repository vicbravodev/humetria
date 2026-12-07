import PersonWeekLineRow from '@/components/attendance/person-week-line-row';
import StackedTable from '@/components/humetria/stacked-table';
import {
    TableBody,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { dayTitle } from '@/lib/attendance/week-text';
import type { AttendancePersonProps } from '@/types';

/**
 * «Últimas semanas» (board Persona): a payroll's fortnight and a month at a glance, up to eight weeks from the one they
 * were hired in, one per row with the ribbon of its days, its hours, its overtime, what is left to resolve and the
 * person's answer; each week opens in «Semana».
 */
export default function PersonWeeks({
    weeks,
    since,
    person,
}: Pick<AttendancePersonProps, 'weeks' | 'person'> & {
    since: AttendancePersonProps['weeksSince'];
}) {
    return (
        <div className="flex flex-col gap-3">
            <div className="overflow-hidden card">
                <StackedTable below="xl">
                    <TableHeader className="bg-muted">
                        <TableRow>
                            <TableHead>Semana</TableHead>
                            <TableHead>Sus días</TableHead>
                            <TableHead className="text-right">Horas</TableHead>
                            <TableHead>Por resolver</TableHead>
                            <TableHead>Respuesta</TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        {weeks.map((line) => (
                            <PersonWeekLineRow
                                key={line.start}
                                line={line}
                                personId={person.id}
                            />
                        ))}
                    </TableBody>
                </StackedTable>
            </div>
            <p className="text-caption text-muted-foreground">
                Cada barra es un día, de lunes a domingo; su altura es lo que
                trabajó, y el color del final, su tiempo extra. Una semana «Sin
                marcas» no se puede confirmar.
                {since !== null && (
                    <span className="ph-mask">
                        {` Empieza en la semana de su ingreso (${dayTitle(since).toLowerCase()}).`}
                    </span>
                )}
            </p>
        </div>
    );
}
