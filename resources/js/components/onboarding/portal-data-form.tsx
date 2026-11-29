import PortalBeneficiaries from '@/components/onboarding/portal-beneficiaries';
import PortalIdentityFields from '@/components/onboarding/portal-identity-fields';
import { Button } from '@/components/ui/button';
import type { useMyOnboardingForm } from '@/hooks/use-my-onboarding-form';

/**
 * Step 2 (`data`) or 3 (`beneficiaries`) of «Mi ingreso»: one form the two share, so saving from either sends both.
 */
export default function PortalDataForm({
    part,
    data,
    maritalStatuses,
    onError,
}: {
    part: 'data' | 'beneficiaries';
    data: ReturnType<typeof useMyOnboardingForm>;
    maritalStatuses: { value: string; label: string }[];
    onError: (errors: Record<string, string>) => void;
}) {
    const { form, submit, addRow, setRow } = data;

    return (
        <form
            className="flex flex-col gap-8"
            onSubmit={(event) => {
                event.preventDefault();
                submit(onError);
            }}
        >
            {part === 'data' ? (
                <PortalIdentityFields
                    form={form}
                    maritalStatuses={maritalStatuses}
                />
            ) : (
                <PortalBeneficiaries
                    form={form}
                    onAdd={addRow}
                    onChange={setRow}
                />
            )}
            <Button
                type="submit"
                disabled={form.processing}
                className="h-14 w-full text-lg font-semibold"
            >
                {form.processing
                    ? 'Guardando…'
                    : part === 'data'
                      ? 'Guardar mis datos'
                      : 'Guardar mis beneficiarios'}
            </Button>
        </form>
    );
}
