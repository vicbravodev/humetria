import CountTabs from '@/components/humetria/count-tabs';
import SearchField from '@/components/humetria/search-field';
import { useQueryFilters } from '@/hooks/use-query-filters';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { index } from '@/routes/tenant/members';
import type { MembersFilters, MembersView } from '@/types';

const TABS: { view: MembersView; label: string }[] = [
    { view: 'members', label: 'Con acceso' },
    { view: 'invitations', label: 'Invitaciones' },
];

/** The address of «Usuarios» with its filters: the search when there is one, the view when it is not the first. */
const toQuery = ({ q, view }: MembersFilters) => ({
    ...(q.trim() === '' ? {} : { q: q.trim() }),
    ...(view === 'members' ? {} : { view }),
});

/**
 * Who has access and the open invitations, each a tab with how many the search found, and the search (in the server)
 * by name or email.
 */
export default function MembersToolbar({
    filters,
    counts,
}: {
    filters: MembersFilters;
    counts: Record<MembersView, number>;
}) {
    const tenantSlug = useTenantSlug();
    const { text, type } = useQueryFilters(
        index.url(tenantSlug),
        filters,
        toQuery,
    );

    return (
        <div className="flex flex-wrap items-center justify-between gap-4">
            <CountTabs
                label="Personas e invitaciones"
                tabs={TABS.map((tab) => ({
                    label: tab.label,
                    count: counts[tab.view],
                    href: index.url(tenantSlug, {
                        query: toQuery({ q: filters.q, view: tab.view }),
                    }),
                    active: filters.view === tab.view,
                }))}
            />
            <SearchField
                label="Buscar por nombre o correo"
                value={text}
                onChange={type}
                className="w-full sm:max-w-[320px]"
            />
        </div>
    );
}
