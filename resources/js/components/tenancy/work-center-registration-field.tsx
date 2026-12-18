import { usePage } from '@inertiajs/react';
import { useState } from 'react';
import FormField from '@/components/form-field';
import OptionCard from '@/components/humetria/option-card';
import { formatEmployerRegistration } from '@/lib/employer-registration';

type RegistrationProps = { companyEmployerRegistration: string | null };

/**
 * Which employer registration with the IMSS the center's report names (Disposiciones de la STPS, Cuarta II): the
 * company's, which follows it when the company changes it, or its own, when the IMSS gave this establishment one.
 */
export default function WorkCenterRegistrationField({
    saved,
    errors,
}: {
    saved: string | null | undefined;
    errors: Partial<Record<string, string>>;
}) {
    const { companyEmployerRegistration } = usePage<RegistrationProps>().props;
    const [own, setOwn] = useState(
        (saved ?? null) !== null ||
            errors['employer_registration'] !== undefined,
    );
    const company =
        companyEmployerRegistration === null
            ? 'La empresa aún no tiene uno: el reporte lleva su razón social y su RFC. Agrégalo en Configuración › Datos legales.'
            : `${formatEmployerRegistration(companyEmployerRegistration)} · si la empresa lo cambia, este centro cambia con él`;

    return (
        <fieldset className="grid gap-2.5">
            <legend className="mb-1.5 text-sm leading-5 font-medium">
                Registro patronal del IMSS
            </legend>
            <OptionCard
                name="employer_registration_source"
                value="company"
                checked={!own}
                onChange={(chosen) => setOwn(!chosen)}
                hint={company}
            >
                Usa el de la empresa
            </OptionCard>
            <OptionCard
                name="employer_registration_source"
                value="own"
                checked={own}
                onChange={setOwn}
                hint="Cuando el IMSS le dio uno a este establecimiento"
                body={
                    own ? (
                        <FormField
                            name="employer_registration"
                            idPrefix="work-center"
                            label="Registro patronal del centro"
                            className="font-mono"
                            autoComplete="off"
                            maxLength={20}
                            defaultValue={
                                saved === null || saved === undefined
                                    ? ''
                                    : formatEmployerRegistration(saved)
                            }
                            hint="Una letra y diez dígitos. Con o sin guiones."
                            error={errors['employer_registration']}
                        />
                    ) : undefined
                }
            >
                Tiene uno propio
            </OptionCard>
        </fieldset>
    );
}
