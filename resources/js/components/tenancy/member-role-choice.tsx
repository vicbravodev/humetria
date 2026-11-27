import InputError from '@/components/humetria/input-error';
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
        <fieldset
            aria-describedby={
                error === undefined ? undefined : 'member-role-error'
            }
        >
            <legend className="mb-2 font-medium">Qué hará en Humetría</legend>
            <div className="grid gap-2.5">
                {roles.map((role) => (
                    <label
                        key={role.value}
                        className="flex min-h-14 cursor-pointer items-start gap-3 rounded-lg border border-input bg-card px-4 py-3 transition-colors duration-100 ease-out hover:bg-muted has-checked:border-2 has-checked:border-primary has-checked:bg-accent has-checked:px-[15px] has-checked:py-[11px] has-focus-visible:outline-2 has-focus-visible:outline-offset-2 has-focus-visible:outline-ring"
                    >
                        <input
                            type="radio"
                            name="role"
                            value={role.value}
                            checked={role.value === choice.value}
                            onChange={() => choice.onChange(role.value)}
                            className="mt-0.5 size-5 shrink-0 accent-primary"
                        />
                        <span className="flex flex-col">
                            <span className="font-medium">{role.label}</span>
                            <span className="text-sm text-muted-foreground">
                                {inviteHint(role.value)}
                            </span>
                        </span>
                    </label>
                ))}
            </div>
            <InputError id="member-role-error" message={error} />
        </fieldset>
    );
}
