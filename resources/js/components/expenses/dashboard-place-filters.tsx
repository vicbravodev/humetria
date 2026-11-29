import Combobox from '@/components/humetria/combobox';
import { Label } from '@/components/ui/label';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import type { Option } from '@/lib/option-search';
import { serverSource } from '@/lib/server-options';
import { options as areaOptions } from '@/routes/tenant/areas';
import { search as peopleSearch } from '@/routes/tenant/expenses/people';
import { options as centerOptions } from '@/routes/tenant/work-centers';
import type { ExpenseDashboardFilters } from '@/types';

type Place = 'center' | 'area' | 'person';

const ALL: Record<Place, Option> = {
    center: { value: '', label: 'Todos los centros' },
    area: { value: '', label: 'Todas las áreas' },
    person: { value: '', label: 'Todas las personas' },
};

const LABELS: Record<Place, string> = {
    center: 'Centro de trabajo',
    area: 'Área',
    person: 'Persona',
};

/** Narrows the dashboard by the center, the area and the person, each searched on the server. */
export default function DashboardPlaceFilters({
    filters,
    onChange,
}: {
    filters: ExpenseDashboardFilters;
    onChange: (next: Partial<ExpenseDashboardFilters>) => void;
}) {
    const tenantSlug = useTenantSlug();
    const urls: Record<Place, string> = {
        center: centerOptions.url(tenantSlug),
        area: areaOptions.url(tenantSlug),
        person: peopleSearch.url(tenantSlug),
    };
    const places: Place[] = ['center', 'area', 'person'];

    return (
        <>
            {places.map((place) => (
                <div key={place} className="grid gap-1.5">
                    <Label htmlFor={`expenses-${place}`}>{LABELS[place]}</Label>
                    <Combobox
                        id={`expenses-${place}`}
                        name={place}
                        source={serverSource(urls[place], [ALL[place]])}
                        defaultValue={filters[place] ?? ALL[place]}
                        placeholder={LABELS[place]}
                        onChange={(option) =>
                            onChange({
                                [place]: option.value === '' ? null : option,
                            })
                        }
                    />
                </div>
            ))}
        </>
    );
}
