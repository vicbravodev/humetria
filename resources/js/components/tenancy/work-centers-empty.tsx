import { Link } from '@inertiajs/react';
import { Factory, SearchX } from 'lucide-react';
import EmptyState from '@/components/humetria/empty-state';
import CreateWorkCenterDialog from '@/components/tenancy/create-work-center-dialog';
import { Button } from '@/components/ui/button';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { index } from '@/routes/tenant/work-centers';
import type { MexicanStateOption, WorkCentersView } from '@/types';

/** No work center in the view: none yet, none archived, or none the search found; each with its next step. */
export default function WorkCentersEmpty({
    view,
    search,
    manage,
}: {
    view: WorkCentersView;
    search: string;
    /** What adding a work center needs; null when the person may not. */
    manage: { states: MexicanStateOption[]; full: boolean } | null;
}) {
    const tenantSlug = useTenantSlug();
    const viewUrl = index.url(tenantSlug, {
        query: view === 'active' ? {} : { archived: '1' },
    });

    if (search !== '') {
        return (
            <EmptyState
                icon={SearchX}
                title={`Ningún centro coincide con «${search}»`}
                action={
                    <Button asChild variant="outline">
                        <Link href={viewUrl}>Quitar la búsqueda</Link>
                    </Button>
                }
            >
                Revisa cómo se escribe o busca por el municipio.
            </EmptyState>
        );
    }

    return view === 'active' ? (
        <EmptyState
            icon={Factory}
            title="Aún no hay centros de trabajo"
            action={
                manage === null ? undefined : (
                    <CreateWorkCenterDialog
                        states={manage.states}
                        full={manage.full}
                    />
                )
            }
        >
            Da de alta cada lugar donde trabaja tu gente: la NOM-035 se aplica
            por centro de trabajo.
        </EmptyState>
    ) : (
        <EmptyState
            icon={Factory}
            title="No hay centros archivados"
            action={
                <Button asChild variant="outline">
                    <Link href={index.url(tenantSlug)}>
                        Ver centros activos
                    </Link>
                </Button>
            }
        >
            Cuando archives un centro de trabajo, aparecerá aquí con su
            historia.
        </EmptyState>
    );
}
