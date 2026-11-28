import RequestFact from '@/components/expenses/request-fact';
import { pesosWithCode } from '@/lib/expenses/pesos';
import { shortDate } from '@/lib/leave/format';
import type { ExpenseRequestDetail } from '@/types';

/**
 * What a request says beyond the strip over it (ReviewContext: who, the days and project, who has it or approved it, until
 * when to prove it): why, when it was asked, its level, what was released, what accounting accepted of it, what is to be
 * returned, and how it was resolved once overdue.
 */
export default function RequestFacts({
    request,
}: {
    request: ExpenseRequestDetail;
}) {
    const facts: [string, string | null][] = [
        ['Motivo', request.reason],
        ['Pedida el', shortDate(request.askedOn)],
        [
            'Nivel de aprobación',
            request.levels > 1 ? `${request.level} de ${request.levels}` : null,
        ],
        [
            'Liberado',
            request.released === null ? null : pesosWithCode(request.released),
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
