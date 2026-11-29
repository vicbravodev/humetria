import { useState } from 'react';
import Pagination from '@/components/humetria/pagination';
import SearchField from '@/components/humetria/search-field';
import RespondentTabs from '@/components/surveys/respondents/respondent-tabs';
import RespondentRow from '@/components/surveys/respondents/respondent-row';
import RespondentSheet from '@/components/surveys/respondents/respondent-sheet';
import { useQueryFilters } from '@/hooks/use-query-filters';
import type { Paginated, SurveyRespondent } from '@/types';

type Filters = { q: string; show: 'answered' | 'pending' };

function emptyText(filters: Filters): string {
    if (filters.q !== '') {
        return `Nadie en esta lista se llama «${filters.q}».`;
    }

    return filters.show === 'pending'
        ? 'Todas las personas invitadas ya contestaron.'
        : 'Todavía nadie contesta esta aplicación.';
}

/** The address of a view of the list: the default (who answered) and an empty search stay out of it. */
function respondentsQuery(
    filters: Filters,
): Partial<Record<keyof Filters, string>> {
    return {
        ...(filters.q === '' ? {} : { q: filters.q }),
        ...(filters.show === 'pending' ? { show: 'pending' } : {}),
    };
}

/** Who answered (or, by roster, who has not), 25 at a time and searched by name on the server: a list, never a wide table. */
export default function RespondentList({
    url,
    respondents,
    keys,
    filters,
    tabs,
}: {
    url: string;
    respondents: Paginated<SurveyRespondent>;
    keys: string[];
    filters: Filters;
    tabs: { answered: number; pending: number | null };
}) {
    const { text, type } = useQueryFilters(url, filters, respondentsQuery);
    const [open, setOpen] = useState<SurveyRespondent | null>(null);

    return (
        <section className="flex flex-col gap-4" aria-labelledby="personas">
            <div className="flex flex-wrap items-center justify-between gap-3">
                <h2 id="personas" className="sr-only">
                    Personas
                </h2>
                <RespondentTabs url={url} tabs={tabs} show={filters.show} />
                <SearchField
                    label="Buscar por nombre"
                    value={text}
                    onChange={type}
                    className="w-full sm:w-80"
                />
            </div>
            {respondents.data.length === 0 ? (
                <p className="card p-6 text-sm text-muted-foreground">
                    {emptyText(filters)}
                </p>
            ) : (
                <ul
                    className="divide-y overflow-hidden card"
                    aria-label={
                        filters.show === 'pending'
                            ? 'Personas que no han contestado'
                            : 'Personas que contestaron'
                    }
                >
                    {respondents.data.map((respondent) => (
                        <RespondentRow
                            key={respondent.id}
                            respondent={respondent}
                            keys={keys}
                            onOpen={() => setOpen(respondent)}
                        />
                    ))}
                </ul>
            )}
            <Pagination
                page={respondents}
                label="Páginas de personas"
                pinned={false}
            />
            <RespondentSheet respondent={open} onClose={() => setOpen(null)} />
        </section>
    );
}
