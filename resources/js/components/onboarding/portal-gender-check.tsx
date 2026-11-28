import InputError from '@/components/humetria/input-error';
import PillChoice from '@/components/humetria/pill-choice';
import { curpGender } from '@/lib/hiring/my-onboarding';

const ANSWERS: { value: 'yes' | 'no'; label: string }[] = [
    { value: 'yes', label: 'Sí, es correcto' },
    { value: 'no', label: 'No' },
];

/** What the CURP says of the person's gender, as soon as it is whole, and whether it is right. */
export default function PortalGenderCheck({
    curp,
    value,
    error,
    onChange,
}: {
    curp: string;
    value: 'yes' | 'no' | '';
    error?: string | undefined;
    onChange: (value: 'yes' | 'no') => void;
}) {
    const gender = curpGender(curp);

    if (gender === null) {
        return null;
    }

    return (
        <div className="flex flex-col gap-3 rounded-xl border bg-muted p-4">
            <p>
                Su CURP dice que su sexo es <strong>{gender}</strong>.
            </p>
            <PillChoice
                name="gender_confirmed"
                legend="¿Es correcto?"
                options={ANSWERS}
                value={value === '' ? null : value}
                onChange={onChange}
            />
            <p className="text-sm text-muted-foreground">
                Si no lo es, Recursos Humanos lo corrige con usted.
            </p>
            <InputError message={error} />
        </div>
    );
}
