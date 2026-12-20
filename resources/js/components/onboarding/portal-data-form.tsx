import PortalBeneficiaries from '@/components/onboarding/portal-beneficiaries';
import PortalIdentityFields from '@/components/onboarding/portal-identity-fields';
import { Button } from '@/components/ui/button';
import type { useMyOnboardingForm } from '@/hooks/use-my-onboarding-form';

/**
 * Step 2 (`data`) or 3 (`beneficiaries`) of «Mi ingreso»: one form the two share, so saving from either sends both;
 * «Guardar y seguir» moves on only once it was saved, and what is wrong keeps the person on the step.
 */
export default function PortalDataForm({
    part,
    data,
    maritalStatuses,
    curpFromPdf,
    onError,
    onSaved,
}: {
    part: 'data' | 'beneficiaries';
    data: ReturnType<typeof useMyOnboardingForm>;
    maritalStatuses: { value: string; label: string }[];
    /** The CURP read from the PDF they handed in, while they have none on file. */
    curpFromPdf: string | null;
    onError: (errors: Record<string, string>) => void;
    /** Moves on to the next step, only once it was saved. */
    onSaved: () => void;
}) {
    const { form, submit, addRow, setRow } = data;

    return (
        <form
            className="flex flex-col gap-8"
            onSubmit={(event) => {
                event.preventDefault();
                submit(onError, onSaved);
            }}
        >
            {part === 'data' ? (
                <PortalIdentityFields
                    form={form}
                    maritalStatuses={maritalStatuses}
                    curpFromPdf={curpFromPdf}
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
                {form.processing ? 'Guardando…' : 'Guardar y seguir'}
            </Button>
        </form>
    );
}
