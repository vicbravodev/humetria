import { pesosWithCode } from '@/lib/expenses/pesos';
import { countOf } from '@/lib/plural';
import type { ExpenseDashboardGroup } from '@/types';

/** What was proven in the period by center, area, person and project (the categories have their own card): the five largest of each. */
export default function DashboardGroups({
    groups,
}: {
    groups: ExpenseDashboardGroup[];
}) {
    return (
        <section
            aria-labelledby="expenses-more-groups"
            className="flex flex-col gap-3"
        >
            <h2
                id="expenses-more-groups"
                className="text-lg leading-7 font-semibold"
            >
                Por centro, área, persona y proyecto
            </h2>
            <div className="@container">
                <div className="grid grid-cols-1 gap-4 @xl:grid-cols-2 @6xl:grid-cols-4">
                    {groups
                        .filter((group) => group.key !== 'categories')
                        .map((group) => (
                            <div
                                key={group.key}
                                className="flex flex-col gap-3 card p-5"
                            >
                                <h3 className="text-sm font-medium text-muted-foreground">
                                    {group.title}
                                </h3>
                                {group.rows.length === 0 ? (
                                    <p className="text-meta text-muted-foreground">
                                        Nada comprobado en el periodo.
                                    </p>
                                ) : (
                                    <ol className="flex flex-col divide-y">
                                        {group.rows.map((row) => (
                                            <li
                                                key={row.id}
                                                className="flex items-baseline justify-between gap-3 py-2"
                                            >
                                                <span className="min-w-0 break-words">
                                                    {row.name}
                                                    <span className="block text-meta text-muted-foreground">
                                                        {countOf(
                                                            row.count,
                                                            'gasto',
                                                            'gastos',
                                                        )}
                                                    </span>
                                                </span>
                                                <span className="shrink-0 font-medium whitespace-nowrap tabular-nums">
                                                    {pesosWithCode(row.amount)}
                                                </span>
                                            </li>
                                        ))}
                                    </ol>
                                )}
                            </div>
                        ))}
                </div>
            </div>
        </section>
    );
}
