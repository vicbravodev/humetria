import { CalendarClock } from 'lucide-react';
import ChooseBox from '@/components/humetria/choose-box';
import DriftTable from '@/components/attendance/drift-table';
import ScheduleRow from '@/components/attendance/schedule-row';
import EmptyState from '@/components/humetria/empty-state';
import Pagination from '@/components/humetria/pagination';
import StackedTable from '@/components/humetria/stacked-table';
import {
    TableBody,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import type { ScheduleSelection } from '@/hooks/use-schedule-selection';
import type {
    Paginated,
    SchedulePerson,
    ScheduleView,
    WeeklyMaximum,
} from '@/types';
import ClearFiltersAction from '@/components/humetria/clear-filters-action';

const EMPTY: Record<ScheduleView, { title: string; text: string }> = {
    all: {
        title: 'Aún no hay personas aquí',
        text: 'Da de alta a las personas del centro en Empleados; después fija su horario aquí.',
    },
    scheduled: {
        title: 'Nadie tiene horario todavía',
        text: 'Fija el horario de cada persona desde «Sin horario»: con él se cuentan bien sus horas extra y sus descansos.',
    },
    unscheduled: {
        title: 'Todas las personas tienen horario',
        text: 'Cuando des de alta a alguien nuevo, aparecerá aquí para fijar el suyo.',
    },
    drifted: {
        title: 'Nadie se aleja de su horario',
        text: 'Aquí aparece quien, en las últimas 4 semanas, trabaja en promedio más de 30 min al día por arriba o por abajo de lo pactado.',
    },
};

/** The people of one tab with their schedules, a page at a time, or why there is nobody. */
export default function SchedulesTable({
    people,
    status,
    searching,
    weeklyMaximum,
    today,
    canManage,
    selection,
}: {
    people: Paginated<SchedulePerson>;
    status: ScheduleView;
    searching: boolean;
    weeklyMaximum: WeeklyMaximum;
    today: string;
    canManage: boolean;
    selection: ScheduleSelection;
}) {
    if (people.total === 0) {
        return (
            <EmptyState
                icon={CalendarClock}
                title={searching ? 'Nadie con ese nombre' : EMPTY[status].title}
                {...(searching ? { action: <ClearFiltersAction /> } : {})}
            >
                {searching
                    ? 'Revisa cómo lo escribiste o busca con otra parte del nombre.'
                    : EMPTY[status].text}
            </EmptyState>
        );
    }

    if (status === 'drifted') {
        return (
            <DriftTable
                people={people}
                weeklyMaximum={weeklyMaximum}
                today={today}
                canManage={canManage}
            />
        );
    }

    return (
        <>
            <StackedTable>
                <TableHeader>
                    <TableRow>
                        {canManage && (
                            <TableHead className="w-10">
                                <ChooseBox
                                    checked={selection.allChosen}
                                    onChange={selection.toggleAll}
                                    name="Elegir a todas las personas de esta página"
                                />
                            </TableHead>
                        )}
                        <TableHead>Persona</TableHead>
                        <TableHead>Semana acordada</TableHead>
                        <TableHead>A la semana</TableHead>
                        {canManage && (
                            <TableHead className="w-14">
                                <span className="sr-only">Acciones</span>
                            </TableHead>
                        )}
                    </TableRow>
                </TableHeader>
                <TableBody>
                    {people.data.map((person) => (
                        <ScheduleRow
                            key={person.id}
                            person={person}
                            weeklyMaximum={weeklyMaximum}
                            today={today}
                            canManage={canManage}
                            chosen={selection.isChosen(person.id)}
                            onChoose={(checked) =>
                                selection.toggle(person.id, checked)
                            }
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
