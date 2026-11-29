import { Link } from '@inertiajs/react';
import Notice from '@/components/humetria/notice';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { leftOutText } from '@/lib/compensation/scenario-draft';
import { index as tabulator } from '@/routes/tenant/compensation/tabulator';

/** Who the cost leaves out, with «Resolver», which opens the data of the contract where each gap is named. */
export default function LeftOutNotice({ people }: { people: number }) {
    const tenantSlug = useTenantSlug();

    return (
        <Notice
            action={
                <Link
                    href={tabulator(tenantSlug)}
                    className="touch-hit font-semibold underline underline-offset-4"
                >
                    Resolver
                </Link>
            }
        >
            {leftOutText(people)}
        </Notice>
    );
}
