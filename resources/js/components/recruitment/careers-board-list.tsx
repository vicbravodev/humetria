import Pagination from '@/components/humetria/pagination';
import CareersFiltersBar from '@/components/recruitment/careers-filters';
import CareersJobCard from '@/components/recruitment/careers-job-card';
import { vacanciesCount } from '@/lib/recruitment/careers-board';
import type { CareersBoardProps } from '@/types';

/** The open vacancies: the filters, a card each, and its pages. A search that finds none says so and keeps the filters. */
export default function CareersBoardList({
    url,
    vacancies,
    filters,
    options,
    openCount,
}: Pick<
    CareersBoardProps,
    'vacancies' | 'filters' | 'options' | 'openCount'
> & {
    url: string;
}) {
    if (openCount === 0) {
        return (
            <p className="rounded-[14px] border border-dashed px-6 py-8 text-center text-muted-foreground">
                Por ahora no tenemos vacantes abiertas. Vuelva pronto:
                publicamos vacantes nuevas seguido.
            </p>
        );
    }

    return (
        <>
            <CareersFiltersBar url={url} filters={filters} options={options} />
            <p
                aria-live="polite"
                className="-mb-3 text-base text-muted-foreground tabular-nums"
            >
                {vacanciesCount(vacancies.total)}
            </p>
            {vacancies.data.length === 0 ? (
                <p className="rounded-[14px] border border-dashed px-6 py-8 text-center text-muted-foreground">
                    Ninguna vacante coincide con su búsqueda. Pruebe con otro
                    puesto o quite un filtro.
                </p>
            ) : (
                <ul className="flex flex-col gap-3">
                    {vacancies.data.map((job) => (
                        <li key={job.url}>
                            <CareersJobCard job={job} />
                        </li>
                    ))}
                </ul>
            )}
            <Pagination
                page={vacancies}
                label="Páginas de vacantes"
                pinned={false}
            />
            <p className="text-base text-muted-foreground">
                Publicamos vacantes nuevas seguido. Al postularse puede pedirnos
                que le avisemos de otras.
            </p>
        </>
    );
}
