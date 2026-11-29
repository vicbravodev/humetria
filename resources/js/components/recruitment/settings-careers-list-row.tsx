import { router } from '@inertiajs/react';
import type { LucideIcon } from 'lucide-react';
import { Plus } from 'lucide-react';
import { useState } from 'react';
import ConfirmDialog from '@/components/humetria/confirm-dialog';
import SettingRow from '@/components/humetria/setting-row';
import SettingsCareersItemSheet from '@/components/recruitment/settings-careers-item-sheet';
import SettingsCareersListItems from '@/components/recruitment/settings-careers-list-items';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { CAREERS_LISTS, withoutItem } from '@/lib/recruitment/careers';
import type { CareersItem, CareersListName } from '@/lib/recruitment/careers';
import { update } from '@/routes/tenant/recruitment/settings/careers';

export type CareersListCopy = {
    icon: LucideIcon;
    title: string;
    description: string;
    add: string;
    /** The noun of one item, for «Editar» and «Quitar». */
    noun: string;
};

/**
 * One list of the careers page (facts, values, benefits, testimonials, steps): its items in order, each edited in a side
 * panel, and the button to add one while there is room.
 */
export default function SettingsCareersListRow({
    list,
    items,
    copy,
    canManage,
}: {
    list: CareersListName;
    items: CareersItem[];
    copy: CareersListCopy;
    canManage: boolean;
}) {
    const tenantSlug = useTenantSlug();
    const { max } = CAREERS_LISTS[list];
    const [editing, setEditing] = useState<number | null>(null);
    const [removing, setRemoving] = useState<number | null>(null);

    return (
        <SettingRow
            icon={copy.icon}
            title={copy.title}
            status={
                <Badge variant={items.length > 0 ? 'secondary' : 'outline'}>
                    {items.length} de {max}
                </Badge>
            }
            description={copy.description}
            action={
                canManage && (
                    <Button
                        variant="outline"
                        disabled={items.length >= max}
                        onClick={() => setEditing(items.length)}
                    >
                        <Plus />
                        {copy.add}
                    </Button>
                )
            }
        >
            <SettingsCareersListItems
                list={list}
                items={items}
                noun={copy.noun}
                actions={
                    canManage
                        ? { onEdit: setEditing, onRemove: setRemoving }
                        : null
                }
            />
            <SettingsCareersItemSheet
                open={editing !== null}
                onOpenChange={(open) => !open && setEditing(null)}
                list={list}
                items={items}
                editing={editing ?? items.length}
                copy={{
                    title: editing === items.length ? copy.add : copy.title,
                    description: copy.description,
                }}
            />
            <ConfirmDialog
                open={removing !== null}
                onOpenChange={(open) => !open && setRemoving(null)}
                title={`¿Quitar ${copy.noun}?`}
                description="Deja de verse en la página de empleos."
                confirmLabel="Quitar"
                onConfirm={() =>
                    router.put(
                        update.url(tenantSlug),
                        withoutItem(list, items, removing ?? -1),
                        {
                            preserveScroll: true,
                            onFinish: () => setRemoving(null),
                        },
                    )
                }
            />
        </SettingRow>
    );
}
