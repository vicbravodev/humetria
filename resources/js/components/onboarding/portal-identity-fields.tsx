import type { InertiaFormProps } from '@inertiajs/react';
import Combobox from '@/components/humetria/combobox';
import PortalField from '@/components/onboarding/portal-field';
import PortalGenderCheck from '@/components/onboarding/portal-gender-check';
import PortalTextField from '@/components/onboarding/portal-text-field';
import { Textarea } from '@/components/ui/textarea';
import type { MyOnboardingForm } from '@/hooks/use-my-onboarding-form';

/** «2. Sus datos para el contrato»: CURP (with what it says of the gender), RFC, NSS and the art. 25 fr. I data. */
export default function PortalIdentityFields({
    form,
    maritalStatuses,
    curpFromPdf,
}: {
    form: InertiaFormProps<MyOnboardingForm>;
    maritalStatuses: { value: string; label: string }[];
    /** The CURP read from the PDF they handed in, while they have none on file. */
    curpFromPdf: string | null;
}) {
    const { data, errors, setData } = form;
    const marital = maritalStatuses.find(
        (option) => option.value === data.marital_status,
    );

    return (
        <section className="flex flex-col gap-4">
            <h2 className="text-h3">2. Sus datos para el contrato</h2>
            <PortalTextField
                id="curp"
                label="CURP"
                value={data.curp}
                error={errors.curp}
                capitals
                maxLength={18}
                help={
                    curpFromPdf !== null && data.curp === curpFromPdf
                        ? 'La tomamos del PDF de su CURP que subió en el paso 1. Revise que sea la suya antes de seguir.'
                        : undefined
                }
                onChange={(value) => setData('curp', value)}
            />
            <PortalGenderCheck
                curp={data.curp}
                value={data.gender_confirmed}
                error={errors.gender_confirmed}
                onChange={(value) => setData('gender_confirmed', value)}
            />
            <PortalTextField
                id="rfc"
                label="RFC con homoclave"
                value={data.rfc}
                error={errors.rfc}
                capitals
                maxLength={13}
                onChange={(value) => setData('rfc', value)}
            />
            <PortalTextField
                id="nss"
                label="Número de seguridad social (NSS)"
                value={data.nss}
                error={errors.nss}
                numeric
                onChange={(value) => setData('nss', value)}
            />
            <PortalField
                id="marital_status"
                label="Estado civil"
                help="La ley lo pide para su contrato (art. 25)."
                error={errors.marital_status}
            >
                <Combobox
                    id="marital_status"
                    name="marital_status"
                    source={{ options: maritalStatuses }}
                    defaultValue={marital}
                    placeholder="Elija una opción"
                    invalid={errors.marital_status !== undefined}
                    onChange={(option) =>
                        setData('marital_status', option.value)
                    }
                />
            </PortalField>
            <PortalTextField
                id="nationality"
                label="Nacionalidad"
                value={data.nationality}
                error={errors.nationality}
                onChange={(value) => setData('nationality', value)}
            />
            <PortalField id="address" label="Domicilio" error={errors.address}>
                <Textarea
                    id="address"
                    rows={2}
                    value={data.address}
                    className="text-base"
                    onChange={(event) => setData('address', event.target.value)}
                />
            </PortalField>
        </section>
    );
}
