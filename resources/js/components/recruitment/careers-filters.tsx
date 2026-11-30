import Combobox from '@/components/humetria/combobox';
import SearchField from '@/components/humetria/search-field';
import { Label } from '@/components/ui/label';
import { useQueryFilters } from '@/hooks/use-query-filters';
import { careersQuery } from '@/lib/recruitment/careers-board';
import type {
    CareersBoardOptions,
    CareersFilters,
    CareersOption,
} from '@/types';

const ALL = { value: '', label: 'Todas' };

/** Narrows the job board on the server: a search by title, and the place, area and mode some open vacancy has. */
export default function CareersFiltersBar({
    url,
    filters,
    options,
}: {
    url: string;
    filters: CareersFilters;
    options: CareersBoardOptions;
}) {
    const { text, type, filter } = useQueryFilters(url, filters, careersQuery);
    const fields: {
        key: 'center' | 'area' | 'mode';
        label: string;
        list: CareersOption[];
    }[] = [
        { key: 'center', label: 'Ubicación', list: options.centers },
        { key: 'area', label: 'Área', list: options.areas },
        { key: 'mode', label: 'Modalidad', list: options.modes },
    ];

    return (
        <div
            role="search"
            className="grid items-end gap-3 md:grid-cols-[minmax(0,1.6fr)_repeat(3,minmax(0,1fr))]"
        >
            <SearchField
                label="Buscar por puesto"
                value={text}
                onChange={type}
            />
            {fields.map(({ key, label, list }) => (
                <div key={key} className="flex min-w-0 flex-col gap-2">
                    <Label htmlFor={`filter-${key}`}>{label}</Label>
                    <Combobox
                        id={`filter-${key}`}
                        name={key}
                        source={{ options: [ALL, ...list] }}
                        defaultValue={
                            list.find(
                                (option) => option.value === filters[key],
                            ) ?? ALL
                        }
                        placeholder="Todas"
                        onChange={(option) => filter({ [key]: option.value })}
                    />
                </div>
            ))}
        </div>
    );
}
