import CountTabs from '@/components/humetria/count-tabs';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { plan } from '@/routes/tenant/seating';

/** The two lists of a center's plan, each with how many it holds: its measures, the default, and its pause agreements. */
export default function PlanTabs({
    workCenterId,
    tab,
    measures,
    agreements,
}: {
    workCenterId: string;
    tab: 'measures' | 'agreements';
    measures: number;
    agreements: number;
}) {
    const tenantSlug = useTenantSlug();
    const href = (next: 'measures' | 'agreements') =>
        plan.url(
            { tenant: tenantSlug, workCenter: workCenterId },
            next === 'measures' ? {} : { query: { tab: next } },
        );

    return (
        <div>
            <CountTabs
                label="Partes del plan"
                tabs={[
                    {
                        label: 'Medidas',
                        count: measures,
                        href: href('measures'),
                        active: tab === 'measures',
                    },
                    {
                        label: 'Acuerdos de pausas',
                        count: agreements,
                        href: href('agreements'),
                        active: tab === 'agreements',
                    },
                ]}
            />
        </div>
    );
}
