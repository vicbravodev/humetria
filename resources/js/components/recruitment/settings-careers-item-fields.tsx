import SettingsCareersItemField from '@/components/recruitment/settings-careers-item-field';
import { CAREERS_LISTS, fieldName } from '@/lib/recruitment/careers';
import type { CareersItem, CareersListName } from '@/lib/recruitment/careers';

type Errors = Partial<Record<string, string>>;

/** The fields of the item a sheet edits, under the names of its place in the list. */
export default function SettingsCareersItemFields({
    list,
    item,
    index,
    errors,
}: {
    list: CareersListName;
    item: CareersItem;
    index: number;
    errors: Errors;
}) {
    const spec = CAREERS_LISTS[list];
    const known = new Set(spec.fields.map((field) => field.key));

    return (
        <>
            {Object.entries(item)
                .filter(([key]) => !known.has(key))
                .map(([key, value]) => (
                    <input
                        key={key}
                        type="hidden"
                        name={fieldName(list, index, key)}
                        value={value}
                    />
                ))}
            {spec.fields.map((field) => (
                <SettingsCareersItemField
                    key={field.key}
                    field={field}
                    name={fieldName(list, index, field.key)}
                    value={item[field.key] ?? ''}
                    error={
                        errors[
                            spec.scalar
                                ? `${list}.${index}`
                                : `${list}.${index}.${field.key}`
                        ]
                    }
                />
            ))}
        </>
    );
}
