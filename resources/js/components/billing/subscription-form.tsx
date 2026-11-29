import { useEffect, useState } from 'react';
import SubscriptionFormBody from '@/components/billing/subscription-form-body';
import { useLivePreview } from '@/hooks/use-live-preview';
import { parseSubscriptionPreview } from '@/lib/billing-preview';
import { planDefaults } from '@/lib/billing-form';
import { preview } from '@/routes/billing/subscriptions';
import type { AccountCompanyRow, AccountKind, ModulesChange } from '@/types';

/**
 * The fields of a company's plan, with what it would cost beside them, asked again as they are typed: nobody accepts a
 * price they have not seen. They start from the plan the company has, or from a new one for the people it already has,
 * each time the panel opens; the tools the plan would take away go up to the panel's main action.
 */
export default function SubscriptionForm({
    company,
    accountKind,
    today,
    errors,
    onModules,
}: {
    company: AccountCompanyRow;
    accountKind: AccountKind;
    today: string;
    errors: Partial<Record<string, string>>;
    onModules: (modules: ModulesChange | null) => void;
}) {
    const defaults = planDefaults(company, today);
    const [choice, setChoice] = useState({
        plan: defaults.plan,
        profile: defaults.profile,
    });
    const [status, setStatus] = useState(defaults.status);
    const {
        anchorRef,
        result,
        errors: refused,
        schedule,
    } = useLivePreview(
        preview.url(company.company_id),
        parseSubscriptionPreview,
    );
    const modules = result?.modules ?? null;

    useEffect(() => {
        onModules(modules);
    }, [modules, onModules]);

    return (
        <div
            ref={anchorRef}
            onChange={schedule}
            onClick={schedule}
            onKeyUp={schedule}
            className="grid items-start gap-6 lg:grid-cols-[minmax(0,1fr)_300px]"
        >
            <SubscriptionFormBody
                defaults={defaults}
                accountKind={accountKind}
                union={company.union}
                choice={choice}
                status={status}
                preview={result}
                errors={{ ...refused, ...errors }}
                onChoice={(next) => {
                    setChoice(next);
                    schedule();
                }}
                onStatus={setStatus}
            />
        </div>
    );
}
