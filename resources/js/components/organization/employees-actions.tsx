import { Link, usePage } from '@inertiajs/react';
import { Upload } from 'lucide-react';
import CreateEmployeeSheet from '@/components/organization/create-employee-sheet';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { useIsUnion } from '@/hooks/use-is-union';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { atLimit } from '@/lib/limits';
import { create as importPage } from '@/routes/tenant/employees/import';
import { index as signupLinks } from '@/routes/tenant/employees/signup-links';
import { index as signupRequests } from '@/routes/tenant/employees/signup-requests';
import type { EmployeeChoices, PlanLimit } from '@/types';

/**
 * What the header of the employees adds people with: the requests and links by which people sign up by themselves (with how
 * many requests wait, when some do), the CSV and the form. Only for who manages the organization, and not in a read-only
 * company; the form is off while the plan has no room for another person. A union loads its roster: it has no links.
 */
export default function EmployeesActions({
    choices,
    limit,
    signupWaiting,
}: {
    choices: EmployeeChoices;
    limit: PlanLimit | null;
    signupWaiting: number;
}) {
    const { tenant } = usePage().props;
    const tenantSlug = useTenantSlug();
    const union = useIsUnion();

    if (tenant?.can.manage_organization !== true) {
        return null;
    }

    return (
        <>
            {!union && (
                <>
                    <Button variant="outline" asChild>
                        <Link href={signupRequests(tenantSlug)}>
                            Solicitudes de alta
                            {signupWaiting > 0 && (
                                <Badge variant="count">
                                    <span className="sr-only">, </span>
                                    {signupWaiting}
                                    <span className="sr-only">
                                        {' '}
                                        por revisar
                                    </span>
                                </Badge>
                            )}
                        </Link>
                    </Button>
                    <Button variant="outline" asChild>
                        <Link href={signupLinks(tenantSlug)}>
                            Enlaces de alta
                        </Link>
                    </Button>
                </>
            )}
            <Button variant="outline" asChild data-tour="import-employees">
                <Link href={importPage(tenantSlug)}>
                    <Upload />
                    Cargar CSV
                </Link>
            </Button>
            <CreateEmployeeSheet choices={choices} full={atLimit(limit)} />
        </>
    );
}
