import { Link } from '@inertiajs/react';
import { AlarmClock, HandCoins, Undo2 } from 'lucide-react';
import DashboardStat from '@/components/expenses/dashboard-stat';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { pesosWithCode } from '@/lib/expenses/pesos';
import { countOf } from '@/lib/plural';
import { index as requests } from '@/routes/tenant/expenses/requests';
import type { ExpenseDashboardSummary } from '@/types';

/** The advances as they stand today, whatever the period: open, with something to return, and overdue. */
export default function DashboardAdvances({
    summary,
}: {
    summary: ExpenseDashboardSummary;
}) {
    const tenantSlug = useTenantSlug();
    const tab = (name: string) =>
        requests.url(tenantSlug, { query: { tab: name } });

    return (
        <section
            aria-labelledby="expenses-advances"
            className="@container flex flex-col gap-3"
        >
            <h2
                id="expenses-advances"
                className="text-lg leading-7 font-semibold"
            >
                Anticipos hoy
            </h2>
            <div className="grid grid-cols-1 gap-4 @xl:grid-cols-3">
                <DashboardStat
                    icon={HandCoins}
                    title="Abiertos"
                    value={pesosWithCode(summary.open.amount)}
                >
                    {countOf(
                        summary.open.count,
                        'anticipo entregado',
                        'anticipos entregados',
                    )}{' '}
                    sin cerrar su comprobación
                </DashboardStat>
                <DashboardStat
                    icon={Undo2}
                    title="Por devolver"
                    value={pesosWithCode(summary.toReturn.amount)}
                >
                    <Link
                        href={tab('pay')}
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
                    icon={AlarmClock}
                    title="Vencidos"
                    value={pesosWithCode(summary.overdue.amount)}
                >
                    <Link
                        href={tab('overdue')}
                        className="touch-hit underline-offset-4 hover:underline"
                    >
                        {countOf(
                            summary.overdue.count,
                            'anticipo vencido',
                            'anticipos vencidos',
                        )}{' '}
                        sin comprobar
                    </Link>
                </DashboardStat>
            </div>
        </section>
    );
}
