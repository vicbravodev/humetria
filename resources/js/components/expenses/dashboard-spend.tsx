import DashboardKpi from '@/components/expenses/dashboard-kpi';
import DayBars from '@/components/humetria/day-bars';
import TrendLine from '@/components/humetria/trend-line';
import { changeText, provenText } from '@/lib/expenses/dashboard';
import { countOf } from '@/lib/plural';
import type {
    ExpenseDashboardSummary,
    ExpenseDashboardTrends,
    ExpenseTally,
} from '@/types';

const amounts = (tallies: ExpenseTally[]): number[] =>
    tallies.map((tally) => Number(tally.amount));

/**
 * The four numbers of the period, each with how it moved against the month before and its small chart: approved and
 * proven (six months), the advances given and still to prove as they stand today (the last seven days) and the overdue.
 */
export default function DashboardSpend({
    summary,
    trends,
}: {
    summary: ExpenseDashboardSummary;
    trends: ExpenseDashboardTrends;
}) {
    const before = trends.months.at(-2)?.month ?? '';
    const aside = (change: number | null, unit: '%' | '') => {
        const text = changeText(change, before, unit);

        return text === null ? null : { text };
    };

    return (
        <section
            aria-labelledby="expenses-spend"
            className="@container flex flex-col gap-3"
        >
            <h2 id="expenses-spend" className="sr-only">
                Gasto del periodo
            </h2>
            <div className="grid grid-cols-1 gap-4 @xl:grid-cols-2 @6xl:grid-cols-4">
                <DashboardKpi
                    title="Aprobado"
                    aside={aside(trends.change.approved, '%')}
                    value={summary.approved.amount}
                    chart={
                        <TrendLine
                            values={amounts(
                                trends.months.map((m) => m.approved),
                            )}
                        />
                    }
                >
                    {countOf(
                        summary.approved.count,
                        'solicitud',
                        'solicitudes',
                    )}{' '}
                    · últimos 6 meses
                </DashboardKpi>
                <DashboardKpi
                    title="Comprobado"
                    aside={aside(trends.change.proven, '%')}
                    value={summary.proven.amount}
                    chart={
                        <TrendLine
                            values={amounts(trends.months.map((m) => m.proven))}
                        />
                    }
                >
                    {provenText(
                        summary.provenPercent,
                        summary.nonDeductiblePercent,
                    )}
                </DashboardKpi>
                <DashboardKpi
                    title="Anticipos entregados"
                    aside={{ text: 'hoy', muted: true }}
                    value={summary.open.amount}
                    chart={
                        <DayBars
                            values={amounts(trends.days.map((d) => d.released))}
                        />
                    }
                >
                    {summary.open.count} por comprobar · últimos 7 días
                </DashboardKpi>
                <DashboardKpi
                    title="Vencidos"
                    aside={aside(trends.change.overdue, '')}
                    value={summary.overdue.amount}
                    chart={
                        <TrendLine
                            tone="destructive"
                            values={amounts(
                                trends.months.map((m) => m.overdue),
                            )}
                        />
                    }
                >
                    Solo lo que falta por comprobar ·{' '}
                    {countOf(summary.overdue.count, 'anticipo', 'anticipos')}
                </DashboardKpi>
            </div>
        </section>
    );
}
