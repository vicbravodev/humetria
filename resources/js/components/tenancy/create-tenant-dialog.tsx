import { Plus } from 'lucide-react';
import { useState } from 'react';
import FormSheet from '@/components/humetria/form-sheet';
import InputError from '@/components/humetria/input-error';
import TenantFormFields from '@/components/tenancy/tenant-form-fields';
import { Button } from '@/components/ui/button';
import { SheetTrigger } from '@/components/ui/sheet';
import { store } from '@/routes/companies';
import type { TenantPrefill } from '@/types';

/** Dar de alta una empresa; when it comes from a demo request, it opens already filled and names who asked. */
export default function CreateTenantDialog({
    prefill,
}: {
    prefill: TenantPrefill | null;
}) {
    const [open, setOpen] = useState(prefill !== null);

    return (
        <FormSheet
            open={open}
            onOpenChange={setOpen}
            trigger={
                <SheetTrigger asChild>
                    <Button>
                        <Plus aria-hidden />
                        Dar de alta empresa
                    </Button>
                </SheetTrigger>
            }
            title="Dar de alta empresa"
            description={`La empresa queda sin iniciar: su prueba de 14 días empieza cuando su responsable entre por primera vez.${
                prefill === null
                    ? ''
                    : ` Viene de la solicitud de ${prefill.contact} (${prefill.email}).`
            }`}
            form={store.form()}
            submit="Dar de alta"
        >
            {(errors) => (
                <>
                    {prefill !== null && (
                        <input
                            type="hidden"
                            name="demo_request_id"
                            value={prefill.demo_request_id}
                        />
                    )}
                    <InputError message={errors['demo_request_id']} />
                    <TenantFormFields errors={errors} prefill={prefill} />
                </>
            )}
        </FormSheet>
    );
}
