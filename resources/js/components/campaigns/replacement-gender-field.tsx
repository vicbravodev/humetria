import InputError from '@/components/humetria/input-error';
import OptionCard from '@/components/humetria/option-card';
import type { ReplacementPool } from '@/types';

/** The gender of who will not answer, with how many people of it are left outside the sample. */
export default function ReplacementGenderField({
    pool,
    error,
}: {
    pool: ReplacementPool[];
    error: string | undefined;
}) {
    return (
        <fieldset
            className="grid gap-3"
            aria-describedby={
                error === undefined ? undefined : 'replacements-gender-error'
            }
        >
            <legend className="mb-1 text-sm leading-none font-medium">
                ¿De qué género son quienes no contestarán?
            </legend>
            {pool.map((option, index) => (
                <OptionCard
                    key={option.gender}
                    name="gender"
                    value={option.gender}
                    defaultChecked={index === 0}
                    disabled={option.available === 0}
                >
                    <span className="flex grow items-center justify-between gap-3">
                        <span className="text-sm font-medium">
                            {option.label}
                        </span>
                        <span className="text-sm font-normal text-muted-foreground">
                            {option.available === 1
                                ? 'queda 1'
                                : `quedan ${option.available}`}
                        </span>
                    </span>
                </OptionCard>
            ))}
            <InputError id="replacements-gender-error" message={error} />
        </fieldset>
    );
}
