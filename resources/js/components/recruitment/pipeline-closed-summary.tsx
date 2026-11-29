import { Link } from '@inertiajs/react';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { describeDate } from '@/lib/calendar-date';
import { show } from '@/routes/tenant/recruitment/vacancies';
import type { PipelineClosed, PipelineView } from '@/types';

/**
 * A closed vacancy at a glance, above its board: when and why it closed, and how its applications ended, each count the
 * way to its view.
 */
export default function PipelineClosedSummary({
    vacancyId,
    closed,
    counts,
}: {
    vacancyId: string;
    closed: PipelineClosed;
    counts: Record<PipelineView, number>;
}) {
    const tenant = useTenantSlug();
    const route = { tenant, vacancy: vacancyId };
    const outcomes = [
        {
            count: closed.hired,
            label: closed.hired === 1 ? 'contratada' : 'contratadas',
            href: show.url(route),
        },
        {
            count: counts.rejected,
            label: 'rechazadas o cerradas',
            href: show.url(route, { query: { view: 'rejected' } }),
        },
        {
            count: counts.withdrawn,
            label: counts.withdrawn === 1 ? 'retirada' : 'retiradas',
            href: show.url(route, { query: { view: 'withdrawn' } }),
        },
    ];

    return (
        <section
            aria-label="Cierre de la vacante"
            className="flex flex-col gap-3 card p-5 md:p-6"
        >
            <p className="font-medium">
                Se cerró el {describeDate(closed.on) ?? closed.on}
                {closed.reason === null ? '.' : `: ${closed.reason}`}
            </p>
            <ul className="flex flex-wrap gap-x-8 gap-y-2">
                {outcomes.map((outcome) => {
                    const text = (
                        <>
                            <b className="text-xl font-semibold tabular-nums">
                                {outcome.count}
                            </b>{' '}
                            <span className="text-muted-foreground">
                                {outcome.label}
                            </span>
                        </>
                    );

                    // A count of none is a fact, not a way to a view.
                    return (
                        <li key={outcome.label}>
                            {outcome.count === 0 ? (
                                text
                            ) : (
                                <Link
                                    href={outcome.href}
                                    className="rounded-sm hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                                >
                                    {text}
                                </Link>
                            )}
                        </li>
                    );
                })}
            </ul>
        </section>
    );
}
