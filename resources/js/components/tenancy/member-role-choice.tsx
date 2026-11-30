import OptionCardGroup from '@/components/humetria/option-card-group';
import { inviteHint } from '@/lib/roles';
import type { RoleOption } from '@/types';

/** What the invited person will do, as option cards (board V3-Roles); the form keeps which one is chosen. */
export default function MemberRoleChoice({
    roles,
    choice,
    error,
}: {
    roles: RoleOption[];
    choice: { value: string; onChange: (value: string) => void };
    error: string | undefined;
}) {
    return (
        <OptionCardGroup
            name="role"
            legend="Qué hará en Humetría"
            options={roles.map((role) => ({
                value: role.value,
                label: role.label,
                hint: inviteHint(role.value),
            }))}
            value={choice.value}
            onChange={choice.onChange}
            error={error}
        />
    );
}
