import { Pencil, Trash2 } from 'lucide-react';
import RowMenu from '@/components/humetria/row-menu';
import { Badge } from '@/components/ui/badge';
import { CAREERS_LISTS, itemSummary } from '@/lib/recruitment/careers';
import type { CareersItem, CareersListName } from '@/lib/recruitment/careers';

/** The items of a list of the careers page, in order, each with «Editar» and, above its minimum, «Quitar». */
export default function SettingsCareersListItems({
    list,
    items,
    noun,
    actions,
}: {
    list: CareersListName;
    items: CareersItem[];
    noun: string;
    /** Null for whoever only reads. */
    actions: {
        onEdit: (index: number) => void;
        onRemove: (index: number) => void;
    } | null;
}) {
    if (items.length === 0) {
        return null;
    }

    const removable = items.length > CAREERS_LISTS[list].min;

    return (
        <ul className="grid divide-y rounded-lg border">
            {items.map((item, index) => (
                <li
                    key={index}
                    className="flex items-center justify-between gap-3 px-4 py-2.5"
                >
                    <span className="min-w-0 text-sm">
                        {itemSummary(list, item)}
                        {list === 'testimonials' && item['consent'] !== '1' && (
                            <Badge variant="outline" className="ml-2">
                                Sin permiso: no se publica
                            </Badge>
                        )}
                    </span>
                    {actions !== null && (
                        <RowMenu
                            label={`Acciones de ${itemSummary(list, item)}`}
                            items={[
                                {
                                    label: `Editar ${noun}`,
                                    icon: Pencil,
                                    onSelect: () => actions.onEdit(index),
                                },
                                ...(removable
                                    ? [
                                          {
                                              label: `Quitar ${noun}`,
                                              icon: Trash2,
                                              onSelect: () =>
                                                  actions.onRemove(index),
                                              destructive: true,
                                          },
                                      ]
                                    : []),
                            ]}
                        />
                    )}
                </li>
            ))}
        </ul>
    );
}
