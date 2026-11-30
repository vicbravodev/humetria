import { useState } from 'react';
import SubscriptionForm from '@/components/billing/subscription-form';
import FormSheet from '@/components/humetria/form-sheet';
import { saveLabel } from '@/lib/billing-preview';
import { update } from '@/routes/billing/subscriptions';
import type { AccountCompanyRow, AccountKind, ModulesChange } from '@/types';

/**
 * Gives a company its plan, or changes the one it has, in the wide side panel: the price beside the fields, before saving.
 * Whoever opens it holds it open. The main action names the tools the plan takes away, as the price beside it says.
 */
export default function SubscriptionDialog({
    company,
    accountKind,
    today,
    open,
    onOpenChange,
}: {
    company: AccountCompanyRow;
    accountKind: AccountKind;
    today: string;
    open: boolean;
    onOpenChange: (open: boolean) => void;
}) {
    const [modules, setModules] = useState<ModulesChange | null>(null);
    const has = company.subscription !== null;

    return (
        <FormSheet
            wide
            open={open}
            onOpenChange={onOpenChange}
            title={`${has ? 'Editar plan' : 'Asignar plan'} · ${company.trade_name}`}
            description="Las herramientas pasan a ser las del plan."
            form={update.form(company.company_id)}
            submit={saveLabel(modules)}
        >
            {(errors) => (
                <SubscriptionForm
                    company={company}
                    accountKind={accountKind}
                    today={today}
                    errors={errors}
                    onModules={setModules}
                />
            )}
        </FormSheet>
    );
}
