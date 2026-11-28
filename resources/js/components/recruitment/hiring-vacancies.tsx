import { Link } from '@inertiajs/react';
import { BriefcaseBusiness, ChevronRight } from 'lucide-react';
import IconTile from '@/components/humetria/icon-tile';
import Pagination from '@/components/humetria/pagination';
import { vacancyLine } from '@/lib/recruitment/hiring';
import { show } from '@/routes/portal/hiring/vacancies';
import type { HiringVacancyRow, Paginated } from '@/types';

/** «Sus vacantes»: where the boss hires or interviews, each with its count and the scorecards that wait for them. */
export default function HiringVacancies({
    slug,
    vacancies,
}: {
    slug: string;
    vacancies: Paginated<HiringVacancyRow>;
}) {
    return (
        <section aria-labelledby="my-vacancies" className="flex flex-col gap-2">
            <h2
                id="my-vacancies"
                className="text-caption font-medium tracking-wide text-muted-foreground uppercase"
            >
                Sus vacantes
            </h2>
            {vacancies.total === 0 ? (
                <p className="text-muted-foreground">
                    Cuando Recursos Humanos lo ponga en una vacante, la verá
                    aquí.
                </p>
            ) : (
                <ul className="flex flex-col gap-3">
                    {vacancies.data.map((vacancy) => (
                        <li key={vacancy.id}>
                            <Link
                                href={show.url({
                                    tenant: slug,
                                    vacancy: vacancy.id,
                                })}
                                className="flex min-h-16 items-center gap-3.5 card p-4 transition-[background-color,scale] duration-150 ease-out hover:bg-accent/50 active:scale-[0.99]"
                            >
                                <IconTile icon={BriefcaseBusiness} />
                                <span className="flex min-w-0 flex-1 flex-col">
                                    <span className="font-semibold">
                                        {vacancy.title}
                                    </span>
                                    <span className="text-muted-foreground">
                                        {vacancyLine(vacancy)}
                                    </span>
                                </span>
                                {vacancy.pending > 0 && (
                                    <span className="rounded-full bg-primary px-2.5 py-0.5 text-sm font-semibold text-primary-foreground tabular-nums">
                                        {vacancy.pending}
                                        <span className="sr-only">
                                            {vacancy.pending === 1
                                                ? ' espera su evaluación'
                                                : ' esperan su evaluación'}
                                        </span>
                                    </span>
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
                page={vacancies}
                label="Páginas de sus vacantes"
                pinned={false}
            />
        </section>
    );
}
