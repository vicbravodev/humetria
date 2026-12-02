import { Users } from 'lucide-react';
import PersonWeekRow from '@/components/attendance/person-week-row';
import EmptyState from '@/components/humetria/empty-state';
import Pagination from '@/components/humetria/pagination';
import StackedTable from '@/components/humetria/stacked-table';
import WeekRibbonLegend from '@/components/humetria/week-ribbon-legend';
import {
    TableBody,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import type { OverviewPerson, OverviewView, Paginated } from '@/types';
import ClearFiltersAction from '@/components/humetria/clear-filters-action';

const EMPTY: Record<OverviewView, { title: string; text: string }> = {
    all: {
        title: 'Nadie en este centro',
        text: 'Cuando des de alta a sus personas, aquí verás su semana.',
    },
    pending: {
        title: 'Nadie sin confirmar',
        text: 'Todas las personas respondieron por esta semana.',
    },
    disputed: {
        title: 'Ninguna semana objetada',
        text: 'Cuando alguien diga que su semana no está bien, aparecerá aquí con su motivo.',
    },
    confirmed: {
        title: 'Aún nadie confirma',
        text: 'Las personas confirman su semana desde «Mi semana» cuando termina el domingo.',
    },
    away: {
        title: 'Nadie ausente toda la semana',
        text: 'Quien estuvo de vacaciones o con permiso sin marcar nada aparece aquí: no tiene semana que responder.',
    },
    at_risk: {
        title: 'Ninguna semana en riesgo',
        text: 'Nadie rebasó un límite ni se acercó al tope de horas extra esta semana.',
    },
};

/** The people of one tab, a page at a time, or why there is nobody. */
export default function PeopleWeeksTable({
    people,
    status,
    searching,
    over,
    canManage,
    weekStart,
}: {
    people: Paginated<OverviewPerson>;
    status: OverviewView;
    searching: boolean;
    over: boolean;
    canManage: boolean;
    weekStart: string;
}) {
    if (people.total === 0) {
        return (
            <EmptyState
                icon={Users}
                title={searching ? 'Nadie con ese nombre' : EMPTY[status].title}
                {...(searching ? { action: <ClearFiltersAction /> } : {})}
            >
                {searching
                    ? 'Revisa cómo lo escribiste o busca con otra parte del nombre.'
                    : EMPTY[status].text}
            </EmptyState>
        );
    }

    return (
        <>
            <StackedTable below="xl">
                <TableHeader>
                    <TableRow>
                        <TableHead>Persona</TableHead>
                        <TableHead>Su semana</TableHead>
                        <TableHead>Avisos</TableHead>
                        <TableHead>Respuesta</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    {people.data.map((person) => (
                        <PersonWeekRow
                            key={person.id}
                            person={person}
                            over={over}
                            canManage={canManage}
                            weekStart={weekStart}
                        />
                    ))}
                </TableBody>
            </StackedTable>
            <WeekRibbonLegend />
            <Pagination
                page={people}
                label="Páginas de personas"
                pinned={false}
            />
        </>
    );
}
