import { ClearFiltersAction, EmptyState } from 'humetria';
import { SearchX } from 'lucide-react';

// The page on screen (usePage().url); outside the app the bundle reads it from here.
Object.assign(globalThis, {
    HumetriaPage: { url: '/admin/aceros-del-norte/employees?q=ramirez&area=3', props: { demoGuide: null } },
});

export const SearchOnly = () => <ClearFiltersAction />;

export const AllFilters = () => <ClearFiltersAction keys={['q', 'area']} label="Quitar filtros" />;

export const InEmptyState = () => (
    <EmptyState icon={SearchX} title="Nadie coincide con «Ramírez»" action={<ClearFiltersAction />}>
        Revisa cómo se escribe el nombre o busca por número de empleado.
    </EmptyState>
);
