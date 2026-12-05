import { Form } from '@inertiajs/react';
import type { ReactNode } from 'react';
import PolicyFields from '@/components/attendance/policy-fields';
import PolicyPreview from '@/components/attendance/policy-preview';
import PolicySaveBar from '@/components/attendance/policy-save-bar';
import { usePolicyDraft } from '@/hooks/use-policy-draft';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { update } from '@/routes/tenant/attendance/policy';
import type { AttendancePolicy } from '@/types';

/**
 * The company's policy next to «Así queda una marca», which follows what RH is choosing before it is saved; read-only
 * (all of it disabled, no save bar) for whoever may not change it.
 */
export default function PolicyForm({
    policy,
    legalCapHours,
    canManage,
    children,
}: {
    policy: AttendancePolicy;
    /** The legal weekly overtime cap of the year in course: the most the internal one may be. */
    legalCapHours: number;
    canManage: boolean;
    /** What goes under the form in its column and saves on its own (the owner's «Los centros pueden cambiarla»). */
    children?: ReactNode;
}) {
    const tenantSlug = useTenantSlug();
    const { draft, change, discard, changes } = usePolicyDraft(policy);

    return (
        // Beside the form from 1280 px: beside the menu of a laptop its column would be too narrow for its choices.
        <div className="grid items-start gap-8 xl:grid-cols-[minmax(0,1fr)_380px]">
            <div className="flex min-w-0 flex-col gap-8">
                <Form
                    {...update.form(tenantSlug)}
                    options={{ preserveScroll: true }}
                    noValidate
                >
                    {({ processing, errors }) => (
                        <fieldset
                            disabled={!canManage}
                            className="flex flex-col gap-8"
                        >
                            <legend className="sr-only">
                                Política de asistencia
                            </legend>
                            <PolicyFields
                                draft={draft}
                                onChange={change}
                                errors={errors}
                                legalCapHours={legalCapHours}
                            />
                            {canManage && (
                                <PolicySaveBar
                                    changes={changes}
                                    processing={processing}
                                    onDiscard={discard}
                                />
                            )}
                        </fieldset>
                    )}
                </Form>
                {children}
            </div>
            <PolicyPreview policy={draft} />
        </div>
    );
}
