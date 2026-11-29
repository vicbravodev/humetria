import { useState } from 'react';
import Pagination from '@/components/humetria/pagination';
import SearchField from '@/components/humetria/search-field';
import RespondentRow from '@/components/surveys/respondents/respondent-row';
import RespondentSheet from '@/components/surveys/respondents/respondent-sheet';
import { useQueryFilters } from '@/hooks/use-query-filters';
import type { Paginated, SurveyRespondent } from '@/types';

/** Who answered, 25 at a time and searched by name on the server: a list, never a wide table, with all answers on request. */
export default function RespondentList({
    url,
    respondents,
    keys,
    filters,
}: {
    url: string;
    respondents: Paginated<SurveyRespondent>;
    keys: string[];
    filters: { q: string };
}) {
    const { text, type } = useQueryFilters(url, filters, (next) =>
        next.q === '' ? {} : { q: next.q },
    );
    const [open, setOpen] = useState<SurveyRespondent | null>(null);

    return (
        <section className="flex flex-col gap-4" aria-labelledby="personas">
            <div className="flex flex-wrap items-center justify-between gap-3">
                <h2 id="personas" className="text-xl font-semibold">
                    Quienes contestaron
                </h2>
                <SearchField
                    label="Buscar por nombre"
                    value={text}
                    onChange={type}
                    className="w-full sm:w-80"
                />
            </div>
            {respondents.data.length === 0 ? (
                <p className="card p-6 text-sm text-muted-foreground">
                    {filters.q === ''
                        ? 'Todavía nadie contesta esta aplicación.'
                        : `Nadie que contestó se llama «${filters.q}».`}
                </p>
            ) : (
                <ul
                    className="divide-y overflow-hidden card"
                    aria-label="Personas que contestaron"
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
