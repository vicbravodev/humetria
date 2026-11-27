import { Form } from '@inertiajs/react';
import { useState } from 'react';
import PortalDatesField from '@/components/expenses/portal-dates-field';
import PortalKindField from '@/components/expenses/portal-kind-field';
import PortalLinesField from '@/components/expenses/portal-lines-field';
import PortalProjectField from '@/components/expenses/portal-project-field';
import InputError from '@/components/humetria/input-error';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { SheetClose } from '@/components/ui/sheet';
import { Spinner } from '@/components/ui/spinner';
import { Textarea } from '@/components/ui/textarea';
import { store } from '@/routes/portal/expenses/requests';
import type { ExpenseOption, PortalExpenseRequest } from '@/types';

/**
 * The person asks for an advance (what it is estimated in, by category) or a reimbursement (what was spent, each with its
 * day and receipt): why, for which project if any and the days of the expense. It never sends by itself and its button is
 * never off: the server says what is missing.
 */
export default function PortalRequestForm({
    slug,
    today,
    categories,
    projects,
}: {
    slug: string;
    today: string;
    categories: ExpenseOption[];
    projects: ExpenseOption[];
}) {
    const [kind, setKind] = useState<PortalExpenseRequest['kind']>('advance');
    const spent = kind === 'reimbursement';

    return (
        <Form
            {...store.form(slug)}
            options={{ preserveScroll: true }}
            className="flex flex-col gap-5 px-4 pb-6"
        >
            {({ processing, errors }) => (
                <>
                    <PortalKindField value={kind} onChange={setKind} />
                    <InputError message={errors['kind']} />
                    <div className="grid gap-2">
                        <Label htmlFor="expense-reason">Motivo</Label>
                        <Textarea
                            id="expense-reason"
                            name="reason"
                            rows={2}
                            maxLength={1000}
                            aria-invalid={
                                errors['reason'] === undefined
                                    ? undefined
                                    : true
                            }
                        />
                        <p className="text-sm text-muted-foreground">
                            Por ejemplo: «Visita a la planta de Monterrey».
                        </p>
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
                        errors={errors}
                    />
                    <div className="flex flex-col gap-2.5">
                        <Button
                            disabled={processing}
                            className="h-14 w-full text-lg font-semibold"
                        >
                            {processing && <Spinner />}
                            Enviar solicitud
                        </Button>
                        <SheetClose asChild>
                            <Button
                                type="button"
                                variant="ghost"
                                className="h-12 w-full text-lg"
                            >
                                Cancelar
                            </Button>
                        </SheetClose>
                    </div>
                </>
            )}
        </Form>
    );
}
