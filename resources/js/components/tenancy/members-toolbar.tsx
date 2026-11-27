import SearchField from '@/components/humetria/search-field';
import { useQueryFilters } from '@/hooks/use-query-filters';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { index } from '@/routes/tenant/members';
import type { MembersFilters } from '@/types';

/** Finds a person or an open invitation by name or email, searched in the server. */
export default function MembersToolbar({
    filters,
}: {
    filters: MembersFilters;
}) {
    const tenantSlug = useTenantSlug();
    const { text, type } = useQueryFilters(
        index.url(tenantSlug),
        filters,
        ({ q }) => (q.trim() === '' ? {} : { q: q.trim() }),
    );

    return (
        <div className="flex flex-wrap items-center justify-between gap-4">
            <SearchField
                label="Buscar por nombre o correo"
                value={text}
                onChange={type}
                className="w-full sm:max-w-[320px]"
            />
        </div>
    );
}
