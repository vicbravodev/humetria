import EmployeeChoiceField from '@/components/organization/employee-choice-field';
import { serverSource } from '@/lib/server-options';
import type { EmployeeChoices, EmployeeRow } from '@/types';

/** The area, searched on the server and chosen by name: one the company lacks is added. */
export default function EmployeeAreaField({
    error,
    choices,
    employee,
    initial = employee?.area ?? '',
}: {
    error: string | undefined;
    choices: Pick<EmployeeChoices, 'areasUrl'>;
    employee: EmployeeRow | undefined;
    /** The area chosen before the form opens, when it comes from elsewhere (the link of a request); empty for none. */
    initial?: string;
}) {
    const area =
        initial === '' ? undefined : { value: initial, label: initial };

    return (
        <EmployeeChoiceField
            name="area"
            label="Área"
            // An area is sent by name: one that does not exist yet is added.
            source={serverSource(
                choices.areasUrl,
                area === undefined ? [] : [area],
                { allowNew: true, byName: true },
            )}
            defaultValue={area}
            error={error}
            allowNew
        />
    );
}
