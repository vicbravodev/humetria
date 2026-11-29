import { Form } from '@inertiajs/react';
import { useState } from 'react';
import PortalDatesField from '@/components/expenses/portal-dates-field';
import PortalKindField from '@/components/expenses/portal-kind-field';
import PortalLinesField from '@/components/expenses/portal-lines-field';
import PortalProjectField from '@/components/expenses/portal-project-field';
import InputError from '@/components/humetria/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { store } from '@/routes/portal/expenses/requests';
import type {
    ExpenseOption,
    PortalExpenseRequest,
    PortalPolicy,
} from '@/types';

/**
 * The person asks for an advance (what it is estimated in, by category) or a reimbursement (what was spent, each with its
 * day and receipt): why, for which project if any and the days of the expense. It never sends by itself and its button is
 * never off: the server says what is missing.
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
    const [kind, setKind] = useState<PortalExpenseRequest['kind']>('advance');
    const spent = kind === 'reimbursement';

    return (
        <Form
            {...store.form(slug)}
            options={{ preserveScroll: true }}
            className="mx-auto flex w-full max-w-md flex-col gap-5 px-4"
        >
            {({ processing, errors }) => (
                <>
                    <PortalKindField value={kind} onChange={setKind} />
                    <InputError message={errors['kind']} />
                    <div className="grid gap-2">
                        <Label htmlFor="expense-reason">¿Para qué es?</Label>
                        <Input
                            id="expense-reason"
                            name="reason"
                            maxLength={1000}
                            placeholder="Por ejemplo: Visita a la planta de Monterrey"
                            className="h-12"
                            aria-invalid={
                                errors['reason'] === undefined
                                    ? undefined
                                    : true
                            }
                        />
                        <InputError message={errors['reason']} />
                    </div>
                    <PortalProjectField
                        projects={projects}
                        error={errors['project_id']}
                    />
                    <PortalDatesField
                        today={today}
                        spent={spent}
                        firstError={errors['starts_on']}
                        lastError={errors['ends_on']}
                    />
                    <PortalLinesField
                        spentBy={spent ? today : null}
                        categories={categories}
                        policy={policy}
                        errors={errors}
                    />
                    <div className="sticky bottom-0 -mx-4 border-t bg-popover px-4 pt-3 pb-[max(1rem,env(safe-area-inset-bottom))]">
                        <Button
                            disabled={processing}
                            className="h-14 w-full text-lg font-semibold"
                        >
                            {processing && <Spinner />}
                            Enviar solicitud
                        </Button>
                    </div>
                </>
            )}
        </Form>
    );
}
