import { router } from '@inertiajs/react';
import OfflineMarkEmpty from '@/components/attendance/offline-mark-empty';
import OfflineMarkHead from '@/components/attendance/offline-mark-head';
import OfflineMarkListItem from '@/components/attendance/offline-mark-list-item';
import OfflineMarkToolbar from '@/components/attendance/offline-mark-toolbar';
import BulkBar from '@/components/humetria/bulk-bar';
import Pagination from '@/components/humetria/pagination';
import { Button } from '@/components/ui/button';
import { useOfflineSelection } from '@/hooks/use-offline-selection';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { selectionPayload } from '@/lib/attendance/offline-marks';
import { verifyMany } from '@/routes/tenant/attendance/offline';
import type { OfflineMarkRow, Paginated } from '@/types';

/**
 * The marks made without a connection that wait for RH, a page at a time, the one in view marked: a table where the list
 * has the width, the same rows stacked beside the mark in view. Whoever resolves chooses among the ones with no flags (the
 * declared time within the interval proved, signed by its key) and marks them correct together; one with a flag is opened.
 */
export default function OfflineMarkList({
    marks,
    selectedId,
    q,
    flags,
    canResolve,
}: {
    marks: Paginated<OfflineMarkRow>;
    selectedId: string | null;
    q: string;
    flags: string;
    canResolve: boolean;
}) {
    const tenantSlug = useTenantSlug();
    // Only the marks with no flags are verified together; one with a flag is opened one by one.
    const selection = useOfflineSelection(
        marks.data
            .filter((mark) => mark.flags.length === 0)
            .map((mark) => mark.id),
    );
    const count = selection.ids.length;

    if (marks.total === 0) {
        return <OfflineMarkEmpty q={q} unflagged={flags === 'none'} />;
    }

    return (
        <div className="flex flex-col gap-3">
            <OfflineMarkToolbar
                q={q}
                unflagged={flags === 'none'}
                canResolve={canResolve}
                all={selection.all}
                onToggleAll={selection.toggleAll}
            />
            <div className="@container overflow-hidden card">
                <OfflineMarkHead canResolve={canResolve} />
                <ul
                    aria-label="Marcas sin conexión"
                    className="divide-y @xl:border-t"
                >
                    {marks.data.map((row) => (
                        <OfflineMarkListItem
                            key={row.id}
                            row={row}
                            selected={row.id === selectedId}
                            choice={
                                canResolve
                                    ? {
                                          checked: selection.ids.includes(
                                              row.id,
                                          ),
                                          onCheck: (checked) =>
                                              selection.toggle(row.id, checked),
                                      }
                                    : null
                            }
                            at={{
                                q,
                                status: 'offline',
                                flags,
                                page: marks.current_page,
                            }}
                        />
                    ))}
                </ul>
                <BulkBar
                    count={count}
                    one="marca elegida"
                    many="marcas elegidas"
                    detail="solo las que no traen banderas"
                    onClear={selection.clear}
                >
                    <Button
                        onClick={() =>
                            router.post(
                                verifyMany.url(tenantSlug),
                                selectionPayload(selection.ids),
                                {
                                    preserveScroll: true,
                                    onSuccess: selection.clear,
                                },
                            )
                        }
                    >
                        Marcar {count} como{' '}
                        {count === 1 ? 'correcta' : 'correctas'}
                    </Button>
                </BulkBar>
            </div>
            <Pagination
                page={marks}
                label="Páginas de marcas sin conexión"
                pinned={false}
            />
        </div>
    );
}
