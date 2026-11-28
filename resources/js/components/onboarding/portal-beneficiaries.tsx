import type { InertiaFormProps } from '@inertiajs/react';
import InputError from '@/components/humetria/input-error';
import PortalBeneficiaryRow from '@/components/onboarding/portal-beneficiary-row';
import { Button } from '@/components/ui/button';
import type {
    BeneficiaryRow,
    MyOnboardingForm,
} from '@/hooks/use-my-onboarding-form';
import { beneficiariesTotal } from '@/lib/hiring/my-onboarding';

/** «3. Sus beneficiarios»: name, relationship and share of each one (art. 501), and what the shares add up to. */
export default function PortalBeneficiaries({
    form,
    onAdd,
    onChange,
}: {
    form: InertiaFormProps<MyOnboardingForm>;
    onAdd: () => void;
    onChange: (index: number, row: BeneficiaryRow) => void;
}) {
    const rows = form.data.beneficiaries;
    const errors: Partial<Record<string, string>> = form.errors;

    return (
        <section className="flex flex-col gap-3">
            <div className="flex flex-col gap-1">
                <h2 className="text-xl font-semibold">3. Sus beneficiarios</h2>
                <p className="text-muted-foreground">
                    Quién recibe su salario y prestaciones pendientes si usted
                    fallece (art. 501). Los porcentajes deben sumar 100 %.
                </p>
            </div>
            {rows.map((row, index) => (
                <PortalBeneficiaryRow
                    key={index}
                    row={row}
                    errors={errors}
                    at={{
                        index,
                        onChange: (changed) => onChange(index, changed),
                        onRemove: () =>
                            form.setData(
                                'beneficiaries',
                                rows.filter((_, at) => at !== index),
                            ),
                    }}
                />
            ))}
            <p className="font-semibold tabular-nums">
                Suman {beneficiariesTotal(rows.map((row) => row.percent))} %
            </p>
            <InputError message={errors['beneficiaries']} />
            <Button
                type="button"
                variant="ghost"
                className="h-12 w-full text-base"
                onClick={onAdd}
            >
                Agregar otra persona
            </Button>
        </section>
    );
}
