import { Link } from '@inertiajs/react';
import CaseCompare from '@/components/expenses/case-compare';
import CaseSpending from '@/components/expenses/case-spending';
import CaseTimeline from '@/components/expenses/case-timeline';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { caseFigures, caseSteps, firstName } from '@/lib/expenses/case';
import { caseStory } from '@/lib/expenses/case-text';
import { show } from '@/routes/tenant/expenses/requests';
import type { ExpenseRequestDetail, PortalExpenseLine } from '@/types';

/**
 * An advance as a case (lienzos FaltoDinero, ResolverVencido, ConfirmarDevolucion): what happened in plain words with what
 * was given against what was accepted, where the money went, and what follows on a line, with the reimbursement of what
 * was missing one click away. Whoever looks reads it; only the actions of the header are for who decides it.
 */
export default function RequestCase({
    request,
    lines,
}: {
    request: ExpenseRequestDetail;
    lines: PortalExpenseLine[];
}) {
    const tenantSlug = useTenantSlug();
    const story = caseStory(request);

    if (story === null) {
        return null;
    }

    const { given, proven } = caseFigures(request);

    return (
        <>
            <section
                aria-labelledby="case-headline"
                className="overflow-hidden card"
            >
                <div className="flex flex-col gap-1.5 p-6">
                    <span className="text-caption text-muted-foreground uppercase">
                        Qué pasó
                    </span>
                    <h2
                        id="case-headline"
                        className="text-2xl leading-8 font-semibold text-balance"
                    >
                        {story.headline}
                    </h2>
                    <p className="max-w-[720px] text-muted-foreground">
                        {story.explanation}
                    </p>
                </div>
                <CaseCompare given={given} proven={proven} gap={story.gap} />
            </section>
            <div className="@container">
                <div className="grid items-start gap-6 @4xl:grid-cols-[minmax(0,1fr)_400px]">
                    <CaseSpending
                        lines={lines}
                        name={firstName(request.name)}
                    />
                    <section
                        aria-labelledby="case-next"
                        className="overflow-hidden card @4xl:col-start-2"
                    >
                        <div className="flex flex-col gap-1 border-b p-6">
                            <span className="text-caption text-muted-foreground uppercase">
                                Ahora sigue
                            </span>
                            <h2
                                id="case-next"
                                className="text-lg font-semibold"
                            >
                                {story.next}
                            </h2>
                        </div>
                        <CaseTimeline steps={caseSteps(request)} />
                        {request.shortfall !== null && (
                            <Link
                                href={show.url({
                                    tenant: tenantSlug,
                                    expenseRequest: request.shortfall.id,
                                })}
                                className="flex items-center justify-between border-t px-6 py-3.5 font-medium text-primary hover:text-foreground"
                            >
                                Ver el reembolso
                                <span aria-hidden>›</span>
                            </Link>
                        )}
                    </section>
                </div>
            </div>
        </>
    );
}
