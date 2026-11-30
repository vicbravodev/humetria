import { Plus } from 'lucide-react';
import { useState } from 'react';
import AccountFormFields from '@/components/billing/account-form-fields';
import FormSheet from '@/components/humetria/form-sheet';
import { Button } from '@/components/ui/button';
import { SheetTrigger } from '@/components/ui/sheet';
import { store, update } from '@/routes/billing/accounts';
import type { AccountDetail, SatOption } from '@/types';

/**
 * Creates a payer account, or, given one, corrects its data, in the side panel: the list or the account stays behind it.
 */
export default function AccountDialog({
    account,
    taxRegimes,
    cfdiUses,
}: {
    account?: AccountDetail;
    taxRegimes: SatOption[];
    cfdiUses: SatOption[];
}) {
    const [open, setOpen] = useState(false);
    const editing = account !== undefined;

    return (
        <FormSheet
            open={open}
            onOpenChange={setOpen}
            trigger={
                <SheetTrigger asChild>
                    {editing ? (
                        <Button variant="outline">Editar datos fiscales</Button>
                    ) : (
                        <Button>
                            <Plus aria-hidden />
                            Nueva cuenta
                        </Button>
                    )}
                </SheetTrigger>
            }
            title={editing ? 'Editar cuenta' : 'Crear cuenta'}
            description={
                editing
                    ? `Corrige los datos de ${account.legal_name}.`
                    : 'Quien paga por una o varias empresas. Después se le vinculan sus empresas y se les asigna un plan.'
            }
            form={editing ? update.form(account.id) : store.form()}
            submit={editing ? 'Guardar' : 'Guardar cuenta'}
        >
            {(errors) => (
                <AccountFormFields
                    errors={errors}
                    taxRegimes={taxRegimes}
                    cfdiUses={cfdiUses}
                    {...(editing ? { account } : {})}
                />
            )}
        </FormSheet>
    );
}
