import ReportListEmpty from '@/components/attendance/report-list-empty';
import ReportPerson from '@/components/attendance/report-person';
import TrackLegend from '@/components/attendance/track-legend';
import CountTabs from '@/components/humetria/count-tabs';
import Pagination from '@/components/humetria/pagination';
import SearchField from '@/components/humetria/search-field';
import { useQueryFilters } from '@/hooks/use-query-filters';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { reportQuery } from '@/lib/attendance/report';
import { legendItems, reportTrack } from '@/lib/attendance/report-week';
import { report } from '@/routes/tenant/attendance';
import type {
    Paginated,
    ReportPerson as Person,
    ReportShow,
    ReportSummary,
} from '@/types';

type Filters = {
    center: string;
    from: string;
    to: string;
    q: string;
    show: ReportShow;
};

/**
 * The people of the period by name, 25 at a time (persona → semana → día): all of them folded, or, under a tab or a search,
 * open; the guide to la línea del día under them, folded.
 */
export default function ReportList({
    people,
    summary,
    filters,
}: {
    people: Paginated<Person>;
    summary: ReportSummary;
    filters: Filters;
}) {
    const tenantSlug = useTenantSlug();
    const url = report.url(tenantSlug);
    const { text, type } = useQueryFilters(url, filters, reportQuery);
    const tabs: { show: ReportShow; label: string; count: number }[] = [
        { show: 'all', label: 'Todas', count: summary.people },
        { show: 'flagged', label: 'Con avisos', count: summary.flaggedPeople },
        {
            show: 'unconfirmed',
            label: 'Sin confirmar',
            count: summary.unconfirmedPeople,
        },
    ];
    const address = (show: ReportShow, q: string) =>
        report.url(tenantSlug, {
            query: reportQuery({ ...filters, show, q }),
        });
    const narrowed = filters.show !== 'all' || filters.q !== '';
    const legend = legendItems(
        people.data.flatMap((person) => person.days.map(reportTrack)),
    );

    return (
        <section aria-labelledby="dias" className="flex flex-col gap-4">
            <div className="flex flex-wrap items-center justify-between gap-4">
                <h2 id="dias" className="text-h3">
                    Día por día
                </h2>
                <div className="flex w-full flex-wrap items-center gap-3 sm:w-auto print:hidden">
                    <CountTabs
                        label="Qué personas ver"
                        tabs={tabs.map((tab) => ({
                            label: tab.label,
                            count: tab.count,
                            href: address(tab.show, filters.q),
                            active: filters.show === tab.show,
                        }))}
                    />
                    <SearchField
                        label="Buscar por nombre"
                        value={text}
                        onChange={type}
                        className="w-full sm:w-60"
                    />
                </div>
            </div>
            {people.total === 0 ? (
                <ReportListEmpty
                    show={filters.show}
                    searching={filters.q !== ''}
                    all={address('all', '')}
                />
            ) : (
                <>
                    <div className="overflow-hidden card">
                        {people.data.map((person) => (
                            <ReportPerson
                                key={person.id}
                                person={person}
                                defaultOpen={narrowed}
                            />
                        ))}
                    </div>
                    <Pagination
                        page={people}
                        label="Páginas de personas"
                        pinned={false}
                    />
                    <TrackLegend items={legend} />
                </>
            )}
        </section>
    );
}
