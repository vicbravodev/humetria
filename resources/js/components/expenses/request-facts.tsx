import RequestFact from '@/components/expenses/request-fact';
import { pesosWithCode } from '@/lib/expenses/pesos';
import { dateSpan, shortDate } from '@/lib/leave/format';
import type { ExpenseRequestDetail } from '@/types';

/**
 * What a request says: who and why, for which days and project, how much, and where it stands (who has it, what was
 * released and until when it is to be proven, what accounting accepted of it, what is to be returned, and how it was
 * resolved once overdue).
 */
export default function RequestFacts({
    request,
}: {
    request: ExpenseRequestDetail;
}) {
    const facts: [string, string | null][] = [
        ['Motivo', request.reason],
        ['Fechas del gasto', dateSpan(request.startsOn, request.endsOn)],
        ['Proyecto o cliente', request.project],
        ['Pedida el', shortDate(request.askedOn)],
        [
            'Nivel de aprobación',
            request.levels > 1 ? `${request.level} de ${request.levels}` : null,
        ],
        ['La tiene', request.approver],
        [
            'Liberado',
            request.released === null ? null : pesosWithCode(request.released),
        ],
        [
            'Comprobar a más tardar',
            request.proofDueOn === null ? null : shortDate(request.proofDueOn),
        ],
        [
            'Comprobado',
            request.proven === null ? null : pesosWithCode(request.proven),
        ],
        [
            'Por devolver',
            request.owed === null ? null : pesosWithCode(request.owed),
        ],
        [
            'Devuelto',
            request.returned === null ? null : pesosWithCode(request.returned),
        ],
        ['Vencido, se resolvió con', request.overdueResolution],
    ];

    return (
        <section aria-label="Solicitud" className="card p-[22px]">
            <dl className="grid gap-5 sm:grid-cols-2">
                {facts.map(([label, value]) =>
                    value === null ? null : (
                        <RequestFact key={label} label={label} value={value} />
                    ),
                )}
            </dl>
        </section>
    );
}
