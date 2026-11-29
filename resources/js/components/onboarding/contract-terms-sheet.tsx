import { PenLine } from 'lucide-react';
import { useState } from 'react';
import FormSheet from '@/components/humetria/form-sheet';
import ContractTermsFields from '@/components/onboarding/contract-terms-fields';
import { Button } from '@/components/ui/button';
import { SheetTrigger } from '@/components/ui/sheet';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { update } from '@/routes/tenant/onboarding/contract';
import type { ContractTermsValues } from '@/types';

type Option = { value: string; label: string };

/**
 * «Completar contrato»: what RH writes on the contract where the accepted offer says nothing (the day and place of payment,
 * the end of a fixed-term contract), or all of it for a hire by hand. It starts from what the contract says today.
 */
export default function ContractTermsSheet({
    fileId,
    terms,
    contractTypes,
    salaryUnits,
}: {
    fileId: string;
    terms: ContractTermsValues;
    contractTypes: Option[];
    salaryUnits: Option[];
}) {
    const tenantSlug = useTenantSlug();
    const [open, setOpen] = useState(false);

    return (
        <FormSheet
            open={open}
            onOpenChange={setOpen}
            title="Completar contrato"
            description="Lo que dejes en blanco queda como dice la oferta aceptada. El periodo de prueba es de 30 días a lo más, o de 180 en un puesto de dirección o especializado (art. 39-A)."
            form={update.form({ tenant: tenantSlug, file: fileId })}
            submit="Guardar contrato"
            trigger={
                <SheetTrigger asChild>
                    <Button variant="outline">
                        <PenLine aria-hidden="true" />
                        Completar contrato
                    </Button>
                </SheetTrigger>
            }
        >
            {(errors) => (
                <ContractTermsFields
                    terms={terms}
                    contractTypes={contractTypes}
                    salaryUnits={salaryUnits}
                    errors={errors}
                />
            )}
        </FormSheet>
    );
}
