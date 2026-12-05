import { Link } from '@inertiajs/react';
import { Clock } from 'lucide-react';
import ClearFiltersAction from '@/components/humetria/clear-filters-action';
import EmptyState from '@/components/humetria/empty-state';
import { Button } from '@/components/ui/button';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { show as policy } from '@/routes/tenant/attendance/policy';
import type { OvertimeTab } from '@/types';

/**
 * What «Horas extra» says with no day to list: that nobody asks to authorize overtime, with the way to the policy, or that
 * the tab or the search holds none.
 */
export default function OvertimeEmpty({
    required,
    tab,
    search,
}: {
    required: boolean;
    tab: OvertimeTab;
    search: string;
}) {
    const tenantSlug = useTenantSlug();

    if (!required) {
        return (
            <EmptyState
                icon={Clock}
                title="Nadie pide autorizar horas extra"
                action={
                    <Button asChild>
                        <Link href={policy(tenantSlug)}>Ir a la política</Link>
                    </Button>
                }
            >
                Cuando tu política o la de un centro pida autorizarlas, aquí
                verás los días con tiempo extra.
            </EmptyState>
        );
    }

    if (search !== '') {
        return (
            <EmptyState
                icon={Clock}
                title="Sin resultados"
                action={<ClearFiltersAction keys={['search']} />}
            >
                {`Nadie con días de horas extra coincide con «${search}».`}
            </EmptyState>
        );
    }

    return tab === 'pending' ? (
        <EmptyState icon={Clock} title="Nada por autorizar">
            Aquí aparecen los días con tiempo extra que esperan una decisión.
        </EmptyState>
    ) : (
        <EmptyState icon={Clock} title="Aún no hay días decididos">
            Aquí aparecen los días que ya se autorizaron o no.
        </EmptyState>
    );
}
