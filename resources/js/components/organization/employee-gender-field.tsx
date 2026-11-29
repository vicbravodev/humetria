import InputError from '@/components/humetria/input-error';
import OptionCard from '@/components/humetria/option-card';
import { cn } from '@/lib/utils';
import type { ChoiceOption } from '@/types';

/** The gender as three side-by-side choices (native radios): the norm uses it to draw the sample. */
export default function EmployeeGenderField({
    genders,
    defaultValue,
    error,
}: {
    genders: ChoiceOption[];
    defaultValue: string | undefined;
    error: string | undefined;
}) {
    return (
        <fieldset
            className="grid gap-2"
            aria-invalid={error === undefined ? undefined : true}
            aria-describedby={
                error === undefined
                    ? 'employee-gender-help'
                    : 'employee-gender-help employee-gender-error'
            }
        >
            <legend className="mb-2 text-sm leading-5 font-medium">
                Género
            </legend>
            <div className="grid grid-cols-3 gap-2">
                {genders.map((gender) => (
                    <OptionCard
                        key={gender.value}
                        name="gender"
                        value={gender.value}
                        defaultChecked={defaultValue === gender.value}
                        hideInput
                        compact
                        className={cn(
                            'min-w-0 justify-center text-center',
                            error !== undefined && 'border-destructive',
                        )}
                    >
                        {gender.label}
                    </OptionCard>
                ))}
            </div>
            <p
                id="employee-gender-help"
                className="text-caption text-muted-foreground"
            >
                Elige «Otro» si prefieres no decirlo. La norma lo usa para
                sortear la muestra.
            </p>
            <InputError id="employee-gender-error" message={error} />
        </fieldset>
    );
}
