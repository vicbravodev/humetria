import CountTabs from '@/components/humetria/count-tabs';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { index } from '@/routes/tenant/vacations/policies';
import type { LeavePoliciesTab } from '@/types';

/** The policies, the default, and to whom each applies: the configuration has its own tab, never under the policies. */
export default function PoliciesTabs({
    tab,
    policies,
}: {
    tab: LeavePoliciesTab;
    /** The active policies. */
    policies: number;
}) {
    const tenantSlug = useTenantSlug();
    const href = (next: LeavePoliciesTab) =>
        index.url(
            tenantSlug,
            next === 'policies' ? {} : { query: { tab: next } },
        );

    return (
        <div>
            <CountTabs
                label="Políticas y a quién le toca"
                tabs={[
                    {
                        label: 'Políticas',
                        count: policies,
                        href: href('policies'),
                        active: tab === 'policies',
                    },
                    {
                        label: 'A quién le toca',
                        href: href('assignments'),
                        active: tab === 'assignments',
                    },
                ]}
            />
        </div>
    );
}
