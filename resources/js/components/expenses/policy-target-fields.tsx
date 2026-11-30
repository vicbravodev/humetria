import { useState } from 'react';
import Combobox from '@/components/humetria/combobox';
import PolicyStaffGroupField from '@/components/expenses/policy-staff-group-field';
import InputError from '@/components/humetria/input-error';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { serverSource } from '@/lib/server-options';
import { options as gradeOptions } from '@/routes/tenant/expenses/grades';
import type { ExpensePolicyRow, ExpensePolicyScope } from '@/types';

const SCOPES: { value: ExpensePolicyScope; label: string }[] = [
    { value: 'default', label: 'Toda la empresa' },
    { value: 'staff_group', label: 'Un grupo de personal' },
    { value: 'job_grade', label: 'Un nivel de puesto' },
];

const isScope = (value: string): value is ExpensePolicyScope =>
    SCOPES.some((scope) => scope.value === value);

/** Whom a policy goes to: the whole company, a staff group or a job grade looked up on the server. */
export default function PolicyTargetFields({
    policy,
    errors,
}: {
    policy: ExpensePolicyRow | null;
    errors: Partial<Record<string, string>>;
}) {
    const tenantSlug = useTenantSlug();
    const [scope, setScope] = useState<ExpensePolicyScope>(
        policy?.scope ?? 'default',
    );

    return (
        <>
            <div className="grid gap-2">
                <Label htmlFor="policy-scope">Aplica a</Label>
                <Select
                    name="scope"
                    value={scope}
                    onValueChange={(value) => {
                        if (isScope(value)) {
                            setScope(value);
                        }
                    }}
                >
                    <SelectTrigger
                        id="policy-scope"
                        aria-invalid={
                            errors['scope'] !== undefined || undefined
                        }
                    >
                        <SelectValue />
                    </SelectTrigger>
                    <SelectContent>
                        {SCOPES.map((option) => (
                            <SelectItem key={option.value} value={option.value}>
                                {option.label}
                            </SelectItem>
                        ))}
                    </SelectContent>
                </Select>
                <InputError message={errors['scope']} />
            </div>
            {scope === 'staff_group' && (
                <PolicyStaffGroupField
                    defaultValue={policy?.staffGroup}
                    error={errors['staff_group']}
                />
            )}
            {scope === 'job_grade' && (
                <div className="grid gap-2">
                    <Label htmlFor="policy-grade">Nivel de puesto</Label>
                    <Combobox
                        id="policy-grade"
                        name="job_grade_id"
                        source={serverSource(gradeOptions.url(tenantSlug), [])}
                        defaultValue={
                            policy?.jobGradeId == null
                                ? undefined
                                : {
                                      value: policy.jobGradeId,
                                      label: policy.target,
                                  }
                        }
                        placeholder="Busca categoría o nivel"
                        invalid={errors['job_grade_id'] !== undefined}
                    />
                    <InputError message={errors['job_grade_id']} />
                </div>
            )}
        </>
    );
}
