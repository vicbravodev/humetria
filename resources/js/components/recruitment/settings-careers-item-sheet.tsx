import FormSheet from '@/components/humetria/form-sheet';
import InputError from '@/components/humetria/input-error';
import SettingsCareersItemFields from '@/components/recruitment/settings-careers-item-fields';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { hiddenFields } from '@/lib/recruitment/careers';
import type { CareersItem, CareersListName } from '@/lib/recruitment/careers';
import { update } from '@/routes/tenant/recruitment/settings/careers';

/**
 * Adds or edits one item of a list of the careers page. The list is saved whole, so the other items go along as hidden
 * fields, each in its place.
 */
export default function SettingsCareersItemSheet({
    open,
    onOpenChange,
    list,
    items,
    editing,
    copy,
}: {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    list: CareersListName;
    items: CareersItem[];
    /** The place of the item being edited; the end of the list for a new one. */
    editing: number;
    copy: { title: string; description: string };
}) {
    const tenantSlug = useTenantSlug();
    const item = items[editing] ?? {};

    return (
        <FormSheet
            open={open}
            onOpenChange={onOpenChange}
            title={copy.title}
            description={copy.description}
            form={update.form(tenantSlug)}
            submit="Guardar"
        >
            {(errors) => (
                <div className="grid gap-5">
                    {hiddenFields(list, items, editing).map((field) => (
                        <input
                            key={field.name}
                            type="hidden"
                            name={field.name}
                            value={field.value}
                        />
                    ))}
                    <SettingsCareersItemFields
                        list={list}
                        item={item}
                        index={editing}
                        errors={errors}
                    />
                    <InputError message={errors[list]} />
                </div>
            )}
        </FormSheet>
    );
}
