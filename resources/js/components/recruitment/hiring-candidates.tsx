import { Link } from '@inertiajs/react';
import { ChevronRight, Users } from 'lucide-react';
import { Badge } from '@/components/ui/badge';
import ClearFiltersAction from '@/components/humetria/clear-filters-action';
import EmptyState from '@/components/humetria/empty-state';
import Initials from '@/components/humetria/initials';
import Pagination from '@/components/humetria/pagination';
import SearchField from '@/components/humetria/search-field';
import { useQueryFilters } from '@/hooks/use-query-filters';
import { shortDate } from '@/lib/calendar-date';
import { show } from '@/routes/portal/hiring/applications';
import { show as vacancyPage } from '@/routes/portal/hiring/vacancies';
import type { HiringCandidateRow, Paginated } from '@/types';

/** The candidates still in the process of one vacancy of the boss, searched by name, each to open and evaluate. */
export default function HiringCandidates({
    slug,
    vacancyId,
    filters,
    candidates,
}: {
    slug: string;
    vacancyId: string;
    filters: { q: string };
    candidates: Paginated<HiringCandidateRow>;
}) {
    const { text, type } = useQueryFilters(
        vacancyPage.url({ tenant: slug, vacancy: vacancyId }),
        filters,
        (next) => (next.q === '' ? {} : { q: next.q }),
    );

    return (
        <section aria-label="Candidatos" className="flex flex-col gap-3">
            <SearchField
                label="Buscar por nombre"
                value={text}
                onChange={type}
            />
            {candidates.total === 0 ? (
                <EmptyState
                    icon={Users}
                    {...(filters.q === ''
                        ? {}
                        : { action: <ClearFiltersAction /> })}
                    title={
                        filters.q === ''
                            ? 'Todavía no hay candidatos en el proceso'
                            : 'Nadie se llama así en esta vacante'
                    }
                >
                    {filters.q === ''
                        ? 'Cuando Recursos Humanos pase a alguien a esta vacante, lo verá aquí.'
                        : 'Revise cómo lo escribió o borre la búsqueda.'}
                </EmptyState>
            ) : (
                <ul className="flex flex-col gap-3">
                    {candidates.data.map((candidate) => (
                        <li key={candidate.applicationId}>
                            <Link
                                href={show.url({
                                    tenant: slug,
                                    application: candidate.applicationId,
                                })}
                                className="flex min-h-16 items-center gap-3.5 card p-4 transition-[background-color,scale] duration-fast ease-out hover:bg-accent active:scale-[0.99] motion-reduce:active:scale-100"
                            >
                                <Initials name={candidate.name} />
                                <span className="flex min-w-0 flex-1 flex-col">
                                    <span className="font-semibold">
                                        {candidate.name}
                                    </span>
                                    <span className="text-muted-foreground">
                                        {candidate.stage} · se postuló el{' '}
                                        {shortDate(candidate.appliedOn)}
                                    </span>
                                </span>
                                {candidate.waitsForMe && (
                                    <Badge>Su evaluación</Badge>
                                )}
                                <ChevronRight
                                    aria-hidden
                                    className="size-5 shrink-0 text-muted-foreground"
                                />
                            </Link>
                        </li>
                    ))}
                </ul>
            )}
            <Pagination
                page={candidates}
                label="Páginas de candidatos"
                pinned={false}
            />
        </section>
    );
}
