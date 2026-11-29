import { Link } from '@inertiajs/react';
import { ChevronRight } from 'lucide-react';
import Initials from '@/components/humetria/initials';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { describeDate } from '@/lib/calendar-date';
import { show } from '@/routes/tenant/telework/reviews';
import type { ReviewRow as Row } from '@/types';

/** One checklist waiting for the Comisión: who sent it, for which place, and since when (pantalla: Canalizacion). */
export default function ReviewRow({ row }: { row: Row }) {
    const tenantSlug = useTenantSlug();
    const sent =
        row.submittedOn === null ? undefined : describeDate(row.submittedOn);

    return (
        <li>
            <Link
                href={show({ tenant: tenantSlug, application: row.id })}
                className="flex items-center gap-3 card px-6 py-5 transition-[background-color,scale] duration-instant ease-out hover:bg-muted focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring active:scale-[0.99] motion-reduce:active:scale-100"
            >
                <Initials name={row.person} className="size-10 text-caption" />
                <div className="flex min-w-0 flex-1 flex-col">
                    <p className="font-medium">{row.person}</p>
                    <p className="text-caption text-muted-foreground">
                        {row.jobTitle} · {row.workplace}
                    </p>
                    <p className="text-caption text-muted-foreground">
                        {row.section === 1
                            ? 'Primera lista'
                            : 'Revisión periódica'}
                        {sent !== undefined && ` · enviada el ${sent}`}
                    </p>
                </div>
                <ChevronRight
                    aria-hidden
                    className="size-5 text-muted-foreground"
                />
            </Link>
        </li>
    );
}
