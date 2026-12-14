import { Form } from '@inertiajs/react';
import PortalDatesField from '@/components/expenses/portal-dates-field';
import PortalLinesField from '@/components/expenses/portal-lines-field';
import PortalProjectField from '@/components/expenses/portal-project-field';
import PortalReasonField from '@/components/expenses/portal-reason-field';
import InputError from '@/components/humetria/input-error';
import { Button } from '@/components/ui/button';
import { store } from '@/routes/portal/expenses/requests';
import type { ExpenseOption, PortalPolicy } from '@/types';

/**
 * The person asks for an advance (P9): why, for which project if any, the days of the expense and what it is estimated in,
 * by category. What was already spent goes through «Por enviar». It never sends by itself and its button is never off: the
 * server says what is missing.
 */
export default function PortalRequestForm({
    slug,
    today,
    categories,
    policy,
    projects,
}: {
    slug: string;
    today: string;
    categories: ExpenseOption[];
    /** The person's policy: each line past it asks why (C-17). */
    policy: PortalPolicy;
    projects: ExpenseOption[];
}) {
    return (
        <Form
            {...store.form(slug)}
            options={{ preserveScroll: true }}
            className="mx-auto flex w-full max-w-md flex-col gap-5 px-4"
        >
            {({ processing, errors }) => (
                <>
                    <input type="hidden" name="kind" value="advance" />
                    <InputError message={errors['kind']} />
                    <PortalReasonField
                        id="expense-reason"
                        label="¿Para qué es?"
                        error={errors['reason']}
                    />
                    <PortalProjectField
                        projects={projects}
                        error={errors['project_id']}
                    />
                    <PortalDatesField
                        today={today}
                        firstError={errors['starts_on']}
                        lastError={errors['ends_on']}
                    />
                    <PortalLinesField
                        categories={categories}
                        policy={policy}
                        errors={errors}
                    />
                    <div className="sticky bottom-0 -mx-4 border-t bg-popover px-4 pt-3 pb-[max(1rem,env(safe-area-inset-bottom))]">
                        <Button
                            loading={processing}
                            className="h-14 w-full text-lg font-semibold"
                        >
                            Enviar solicitud
                        </Button>
                    </div>
                </>
            )}
        </Form>
    );
}
