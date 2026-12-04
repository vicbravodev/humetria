import CountTabs from '@/components/humetria/count-tabs';
import Pagination from '@/components/humetria/pagination';
import SearchField from '@/components/humetria/search-field';
import ConversationRow from '@/components/conversations/conversation-row';
import ConversationsEmpty from '@/components/conversations/conversations-empty';
import { useQueryFilters } from '@/hooks/use-query-filters';
import { inboxQuery } from '@/lib/conversations';
import { cn } from '@/lib/utils';
import { index } from '@/routes/conversations';
import type { InboxFilters, InboxRow, InboxView, Paginated } from '@/types';

const VIEWS: { view: InboxView; label: string }[] = [
    { view: 'all', label: 'Todas' },
    { view: 'unread', label: 'Sin leer' },
    { view: 'unanswered', label: 'Sin contestar' },
];

/** The conversations, searched and paged in the server: by contact, company or phone, and by what they wait for. */
export default function ConversationList({
    filters,
    counts,
    inbox,
    openId,
    className,
}: {
    filters: InboxFilters;
    counts: Record<InboxView, number>;
    inbox: Paginated<InboxRow>;
    openId: string | null;
    className?: string | undefined;
}) {
    const { text, type } = useQueryFilters(index.url(), filters, inboxQuery);

    return (
        <section
            aria-label="Lista de conversaciones"
            className={cn('flex min-w-0 flex-col gap-3', className)}
        >
            <div role="search">
                <SearchField
                    label="Buscar empresa, contacto o teléfono"
                    value={text}
                    onChange={type}
                />
            </div>
            <CountTabs
                label="Estado de las conversaciones"
                tabs={VIEWS.map(({ view, label }) => ({
                    label,
                    count: counts[view],
                    href: index.url({
                        query: inboxQuery({ ...filters, view }),
                    }),
                    active: filters.view === view,
                }))}
            />
            {inbox.data.length === 0 ? (
                <ConversationsEmpty filters={filters} />
            ) : (
                <ul className="card">
                    {inbox.data.map((row) => (
                        <ConversationRow
                            key={row.id}
                            row={row}
                            filters={filters}
                            page={inbox.current_page}
                            open={row.id === openId}
                        />
                    ))}
                </ul>
            )}
            <Pagination
                pinned={false}
                previous="Más recientes"
                next="Más antiguas"
                page={inbox}
                label="Páginas de conversaciones"
            />
        </section>
    );
}
