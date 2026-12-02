import { Link } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import PrintButton from '@/components/humetria/print-button';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { center } from '@/routes/tenant/telework';

/** What the dossier does on screen and hides on paper: go back to the center and open its printed document. */
export default function DossierToolbar({
    workCenterId,
    printUrl,
}: {
    workCenterId: string;
    printUrl: string;
}) {
    const tenantSlug = useTenantSlug();
    return (
        <div className="flex flex-wrap items-center justify-between gap-3 print:hidden">
            <Link
                href={center({ tenant: tenantSlug, workCenter: workCenterId })}
                className="flex min-h-11 w-fit items-center gap-1.5 rounded-sm text-sm text-muted-foreground hover:text-foreground focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
            >
                <ArrowLeft aria-hidden="true" className="size-[18px]" />
                Centro de trabajo
            </Link>
            <PrintButton href={printUrl} />
        </div>
    );
}
