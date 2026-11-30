import { Link } from '@inertiajs/react';
import { BriefcaseBusiness, SearchX } from 'lucide-react';
import ClearFiltersAction from '@/components/humetria/clear-filters-action';
import EmptyState from '@/components/humetria/empty-state';
import { Button } from '@/components/ui/button';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { create } from '@/routes/tenant/recruitment/vacancies';
import type { VacancyListFilters, VacancyTab } from '@/types';

const EMPTY: Record<VacancyTab, { title: string; text: string }> = {
    open: {
        title: 'Aún no tienes vacantes abiertas',
        text: 'Crea una vacante con su perfil y su rango; al publicarla recibe postulaciones.',
    },
    draft: {
        title: 'Sin borradores',
        text: 'Lo que guardes sin publicar aparece aquí.',
    },
    closed: {
        title: 'Sin vacantes cerradas',
        text: 'Las vacantes que cierres se quedan aquí con su historial.',
    },
};

/** The list without vacancies: nothing matched the search, or the tab has none yet, with the way to create one. */
export default function VacanciesEmpty({
    tab,
    filters,
    canManage,
}: {
    tab: VacancyTab;
    filters: VacancyListFilters;
    canManage: boolean;
}) {
    const tenantSlug = useTenantSlug();

    if (filters.q !== '' || filters.center !== null) {
        return (
            <EmptyState
                icon={SearchX}
                title="Ninguna vacante coincide"
                action={
                    <ClearFiltersAction
                        keys={['q', 'center']}
                        label="Quitar filtros"
                    />
                }
            >
                Prueba con otro puesto o con otro centro de trabajo.
            </EmptyState>
        );
    }

    return (
        <EmptyState
            icon={BriefcaseBusiness}
            title={EMPTY[tab].title}
            action={
                canManage && tab !== 'closed' ? (
                    <Button asChild>
                        <Link href={create(tenantSlug)}>Crear vacante</Link>
                    </Button>
                ) : undefined
            }
        >
            {EMPTY[tab].text}
        </EmptyState>
    );
}
