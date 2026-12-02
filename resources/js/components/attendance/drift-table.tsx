import DriftRow from '@/components/attendance/drift-row';
import Pagination from '@/components/humetria/pagination';
import StackedTable from '@/components/humetria/stacked-table';
import {
    TableBody,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import type { Paginated, SchedulePerson, WeeklyMaximum } from '@/types';

/**
 * «Desfasados»: the people whose average day of the last 4 weeks is more than 30 minutes away from the one agreed, a page
 * at a time. An old schedule makes overtime every week: here it shows before the payroll.
 */
export default function DriftTable({
    people,
    weeklyMaximum,
    today,
    canManage,
}: {
    people: Paginated<SchedulePerson>;
    weeklyMaximum: WeeklyMaximum;
    today: string;
    canManage: boolean;
}) {
    return (
        <>
            <p className="text-sm text-pretty text-muted-foreground">
                Quien en las últimas 4 semanas trabaja en promedio más de 30 min
                al día por arriba o por abajo de lo pactado. Los dos promedios
                cuentan los mismos días medidos: si su horario tiene días de
                distinta duración (8 h entre semana y 5 h el sábado), lo pactado
                en promedio queda entre ambos. Un horario viejo genera tiempo
                extra cada semana: aquí se ve antes de la nómina.
            </p>
            <StackedTable>
                <TableHeader>
                    <TableRow>
                        <TableHead>Persona</TableHead>
                        <TableHead>Pactado en promedio</TableHead>
                        <TableHead>Trabaja en promedio</TableHead>
                        <TableHead>Diferencia</TableHead>
                        {canManage && (
                            <TableHead>
                                <span className="sr-only">Acciones</span>
                            </TableHead>
                        )}
                    </TableRow>
                </TableHeader>
                <TableBody>
                    {people.data.map((person) => (
                        <DriftRow
                            key={person.id}
                            person={person}
                            weeklyMaximum={weeklyMaximum}
                            today={today}
                            canManage={canManage}
                        />
                    ))}
                </TableBody>
            </StackedTable>
            <Pagination
                page={people}
                label="Páginas de personas"
                pinned={false}
            />
        </>
    );
}
