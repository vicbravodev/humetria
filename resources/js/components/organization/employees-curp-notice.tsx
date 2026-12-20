import { Link } from '@inertiajs/react';
import Notice from '@/components/humetria/notice';
import { Button } from '@/components/ui/button';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { withoutCurpText } from '@/lib/employee-curp';
import { employeeQuery } from '@/lib/employees';
import { index } from '@/routes/tenant/employees';
import type { CurpDue, EmployeeFilters } from '@/types';

/**
 * The active people without a CURP, which the record for the authority names each person by (Disposición Cuarta, fr.
 * III), with the day the company's size puts on it; the action shows only them, or everyone again.
 */
export default function EmployeesCurpNotice({
    filters,
    count,
    due,
}: {
    filters: EmployeeFilters;
    count: number;
    due: CurpDue | null;
}) {
    const tenantSlug = useTenantSlug();
    const text = withoutCurpText(count, due);
    const showing = filters.without_curp;
    const href = index.url(tenantSlug, {
        query: employeeQuery({
            ...filters,
            status: 'active',
            without_email: false,
            without_curp: !showing,
        }),
    });

    return (
        <Notice
            data-test="curp-notice"
            action={
                <Button
                    variant="outline"
                    size="sm"
                    asChild
                    className="border-warning-foreground bg-transparent text-warning-foreground hover:bg-card hover:text-warning-foreground"
                >
                    <Link href={href} preserveScroll>
                        {showing ? 'Ver a todas' : text.action}
                    </Link>
                </Button>
            }
        >
            <span>
                <strong>{text.fact}</strong> {text.why}
            </span>
        </Notice>
    );
}
