import { useForm } from '@inertiajs/react';
import { useState } from 'react';
import SaveBar from '@/components/humetria/save-bar';
import RulesAccounting from '@/components/expenses/rules-accounting';
import RulesAdvances from '@/components/expenses/rules-advances';
import RulesApproval from '@/components/expenses/rules-approval';
import RulesPreview from '@/components/expenses/rules-preview';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import {
    changedRules,
    rulesChangedText,
    rulesDraftOf,
    rulesToSend,
} from '@/lib/expenses/rules';
import type { ExpenseRulesSetter } from '@/lib/expenses/rules';
import { update } from '@/routes/tenant/expenses/settings';
import type { ExpenseSettingData } from '@/types';

/**
 * The rules of Gastos for the whole company (lienzo AjustesReglas): «Aprobación», «Anticipos» and «Contabilidad» at the left, «Así
 * quedaría» at the right as the controls move, and the bar of saving floating at the bottom with what changed.
 */
export default function RulesForm({
    setting,
}: {
    setting: ExpenseSettingData;
}) {
    const tenantSlug = useTenantSlug();
    const [saved, setSaved] = useState(() => rulesDraftOf(setting));
    const form = useForm(saved);
    const set: ExpenseRulesSetter = (key, value) =>
        form.setData((data) => ({ ...data, [key]: value }));
    const changed = changedRules(form.data, saved);

    return (
        <form
            aria-label="Reglas"
            noValidate
            onSubmit={(event) => {
                event.preventDefault();
                form.transform(rulesToSend);
                form.submit(update(tenantSlug), {
                    preserveScroll: true,
                    onSuccess: () => setSaved(form.data),
                });
            }}
            className="grid max-w-[1120px] items-start gap-6 xl:grid-cols-[minmax(0,1fr)_340px]"
        >
            <div className="flex min-w-0 flex-col gap-9">
                <RulesApproval
                    rules={form.data}
                    errors={form.errors}
                    set={set}
                />
                <RulesAdvances
                    rules={form.data}
                    error={form.errors.proof_business_days}
                    set={set}
                />
                <RulesAccounting
                    rules={form.data}
                    error={form.errors.undo_days}
                    set={set}
                />
            </div>
            <RulesPreview rules={form.data} />
            {/* In the column of the settings, and as far from the end of the page as it floats from the bottom: with the
                scroll at its end the last card is whole above it. */}
            <SaveBar
                className="mb-[calc(var(--tab-bar-clearance)+3.75rem)] md:mb-20"
                status={rulesChangedText(changed)}
                label="Guardar cambios"
                processing={form.processing}
                onDiscard={
                    changed.length === 0
                        ? undefined
                        : () => {
                              form.setData(saved);
                              form.clearErrors();
                          }
                }
            />
        </form>
    );
}
