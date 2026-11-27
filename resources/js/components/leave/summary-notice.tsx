import { Link } from '@inertiajs/react';
import Notice from '@/components/humetria/notice';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { countOf } from '@/lib/plural';
import { index as balances } from '@/routes/tenant/vacations/balances';
import type { LeaveSummary } from '@/types';

/**
 * The notices of the overview: what is missing for the days to be given, a notice each with the link that fixes it
 * (no start date: nobody is given days; statements without acknowledgment).
 */
export default function SummaryNotice({ summary }: { summary: LeaveSummary }) {
    const tenantSlug = useTenantSlug();
    const lines = [
        {
            show: summary.missingStartDate > 0,
            text: `${countOf(summary.missingStartDate, 'persona no tiene', 'personas no tienen')} fecha de ingreso: sin ella no se les otorgan días.`,
            link: 'Completar',
            tab: 'missing',
        },
        {
            show: summary.statementsUnacknowledged > 0,
            text: `${countOf(summary.statementsUnacknowledged, 'constancia anual sin acuse', 'constancias anuales sin acuse')}.`,
            link: 'Ver quiénes',
            tab: 'statements',
        },
    ].filter((line) => line.show);

    if (lines.length === 0) {
        return null;
    }

    return (
        <div className="flex flex-col gap-3">
            {lines.map((line) => (
                <Notice
                    key={line.tab}
                    action={
                        <Link
                            href={balances.url(tenantSlug, {
                                query: { tab: line.tab },
                            })}
                            className="touch-hit font-semibold underline underline-offset-4"
                        >
                            {line.link} →
                        </Link>
                    }
                >
                    {line.text}
                </Notice>
            ))}
        </div>
    );
}
