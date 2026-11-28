import type { CareersVacancy } from '@/types';

/** «Dónde trabajará»: the center's photo, its public address, how to get there, whom the person reports to and the team. */
export default function CareersWhere({
    where,
    title,
}: {
    where: NonNullable<CareersVacancy['where']>;
    title: string;
}) {
    const rows = [
        { label: 'Dirección', value: where.address },
        { label: 'Cómo llegar', value: where.howToGetThere },
        { label: 'Le reporta a', value: where.reportsTo },
        { label: 'Su equipo', value: where.team },
    ].filter((row) => row.value !== null);

    return (
        <div className="grid grid-cols-[repeat(auto-fit,minmax(260px,1fr))] items-start gap-4">
            {where.photo !== null && (
                <img
                    src={where.photo}
                    alt={`El lugar de trabajo de ${title}`}
                    loading="lazy"
                    className="aspect-[4/3] w-full rounded-2xl object-cover"
                />
            )}
            {rows.length > 0 && (
                <dl className="flex flex-col gap-3.5">
                    {rows.map((row) => (
                        <div key={row.label}>
                            <dt className="text-xs font-medium tracking-wide text-muted-foreground uppercase">
                                {row.label}
                            </dt>
                            <dd className="mt-0.5 text-base whitespace-pre-line">
                                {row.value}
                            </dd>
                        </div>
                    ))}
                </dl>
            )}
        </div>
    );
}
