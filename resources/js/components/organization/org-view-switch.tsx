import CountTabs from '@/components/humetria/count-tabs';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { index, quality } from '@/routes/tenant/org-chart';

/** Organigrama | Lista: the same people drawn as a chart, or as the table that is also the accessible view. */
export default function OrgViewSwitch({
    current,
}: {
    current: 'chart' | 'list';
}) {
    const tenantSlug = useTenantSlug();

    return (
        <div className="print:hidden">
            <CountTabs
                label="Vista del organigrama"
                tabs={[
                    {
                        label: 'Organigrama',
                        href: index(tenantSlug),
                        active: current === 'chart',
                    },
                    {
                        label: 'Lista',
                        href: quality(tenantSlug),
                        active: current === 'list',
                    },
                ]}
            />
        </div>
    );
}
