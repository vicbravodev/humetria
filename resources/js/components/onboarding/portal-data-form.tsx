import PortalBeneficiaries from '@/components/onboarding/portal-beneficiaries';
import PortalIdentityFields from '@/components/onboarding/portal-identity-fields';
import { Button } from '@/components/ui/button';
import { useMyOnboardingForm } from '@/hooks/use-my-onboarding-form';
import type { MyContractData, MyIdentity } from '@/types';

/** Sections 2 and 3 of «Mi ingreso», sent together with «Guardar mis datos». */
export default function PortalDataForm({
    slug,
    data,
    maritalStatuses,
}: {
    slug: string;
    data: { identity: MyIdentity; contract: MyContractData };
    maritalStatuses: { value: string; label: string }[];
}) {
    const { form, submit, addRow, setRow } = useMyOnboardingForm(
        slug,
        data.identity,
        data.contract,
    );

    return (
        <form
            className="flex flex-col gap-8"
            onSubmit={(event) => {
                event.preventDefault();
                submit();
            }}
        >
            <PortalIdentityFields
                form={form}
                maritalStatuses={maritalStatuses}
            />
            <PortalBeneficiaries form={form} onAdd={addRow} onChange={setRow} />
            <Button
                type="submit"
                disabled={form.processing}
                className="h-14 w-full text-lg font-semibold"
            >
                {form.processing ? 'Guardando…' : 'Guardar mis datos'}
            </Button>
        </form>
    );
}
