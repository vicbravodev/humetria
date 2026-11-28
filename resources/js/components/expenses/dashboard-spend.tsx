import {
    BadgeCheck,
    FileWarning,
    ReceiptText,
    TriangleAlert,
} from 'lucide-react';
import DashboardStat from '@/components/expenses/dashboard-stat';
import { nonDeductibleText } from '@/lib/expenses/dashboard';
import { pesosWithCode } from '@/lib/expenses/pesos';
import { countOf } from '@/lib/plural';
import type { ExpenseDashboardSummary } from '@/types';

/**
 * What was spent in the period: approved (by the day each request was asked), proven (by the day it was spent), the lines
 * above the policy and the invoices the SAT refused.
 */
export default function DashboardSpend({
    summary,
}: {
    summary: ExpenseDashboardSummary;
}) {
    return (
        <section
            aria-labelledby="expenses-spend"
            className="@container flex flex-col gap-3"
        >
            <h2 id="expenses-spend" className="sr-only">
                Gasto del periodo
            </h2>
            <div className="grid grid-cols-1 gap-4 @xl:grid-cols-2 @6xl:grid-cols-[minmax(0,1.4fr)_minmax(0,1.4fr)_minmax(0,1fr)_minmax(0,1fr)]">
                <DashboardStat
                    icon={BadgeCheck}
                    title="Aprobado"
                    value={pesosWithCode(summary.approved.amount)}
                    lead
                >
                    {countOf(
                        summary.approved.count,
                        'solicitud',
                        'solicitudes',
                    )}{' '}
                    · pedido en el periodo y aprobado por jefes y contabilidad
                </DashboardStat>
                <DashboardStat
                    icon={ReceiptText}
                    title="Comprobado"
                    value={pesosWithCode(summary.proven.amount)}
                    lead
                >
                    {countOf(
                        summary.proven.count,
                        'gasto aceptado',
                        'gastos aceptados',
                    )}{' '}
                    · {nonDeductibleText(summary.nonDeductiblePercent)}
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
