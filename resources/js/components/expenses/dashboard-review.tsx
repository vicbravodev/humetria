import { Link } from '@inertiajs/react';
import { FileWarning, TriangleAlert, Undo2 } from 'lucide-react';
import DashboardStat from '@/components/expenses/dashboard-stat';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { pesosWithCode } from '@/lib/expenses/pesos';
import { countOf } from '@/lib/plural';
import { index as requests } from '@/routes/tenant/expenses/requests';
import type { ExpenseDashboardSummary } from '@/types';

/** What asks for a look besides the four numbers: the advances with something to return, today, and the period's lines above the policy or of an invoice the SAT refused. */
export default function DashboardReview({
    summary,
}: {
    summary: ExpenseDashboardSummary;
}) {
    const tenantSlug = useTenantSlug();

    return (
        <section
            aria-labelledby="expenses-review"
            className="@container flex flex-col gap-3"
        >
            <h2
                id="expenses-review"
                className="text-lg leading-7 font-semibold"
            >
                Para revisar
            </h2>
            <div className="grid grid-cols-1 gap-4 @xl:grid-cols-3">
                <DashboardStat
                    icon={Undo2}
                    title="Por devolver"
                    value={pesosWithCode(summary.toReturn.amount)}
                >
                    <Link
                        href={requests.url(tenantSlug, {
                            query: { tab: 'pay' },
                        })}
                        className="touch-hit underline-offset-4 hover:underline"
                    >
                        {countOf(
                            summary.toReturn.count,
                            'anticipo',
                            'anticipos',
                        )}{' '}
                        con sobrante por devolver
                    </Link>
                </DashboardStat>
                <DashboardStat
                    icon={TriangleAlert}
                    title="Exceden la política"
                    value={String(summary.exceeding)}
                >
                    Gastos del periodo arriba del tope de su categoría
                </DashboardStat>
                <DashboardStat
                    icon={FileWarning}
                    title="Facturas con problema"
                    value={String(summary.cfdiCancelled + summary.cfdiNotFound)}
                >
                    {summary.cfdiCancelled} canceladas · {summary.cfdiNotFound}{' '}
                    no están en el SAT
                </DashboardStat>
            </div>
        </section>
    );
}
