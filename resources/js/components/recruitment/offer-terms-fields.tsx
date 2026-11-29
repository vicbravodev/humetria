import Combobox from '@/components/humetria/combobox';
import DatePicker from '@/components/humetria/date-picker';
import InputError from '@/components/humetria/input-error';
import OfferPayFields from '@/components/recruitment/offer-pay-fields';
import OfferProbationFields from '@/components/recruitment/offer-probation-fields';
import VacancyField from '@/components/recruitment/vacancy-field';
import { Textarea } from '@/components/ui/textarea';
import { CONTRACT_TYPES } from '@/lib/recruitment/vacancies';
import { invalid, optionOf } from '@/lib/recruitment/vacancy-form';
import type { OfferTermsValues } from '@/types';

type Errors = Partial<Record<string, string>>;

/** The terms of an offer: the pay, the first day, the contract and its probation, what else it promises and its last day. */
export default function OfferTermsFields({
    terms,
    today,
    errors,
}: {
    terms: OfferTermsValues;
    today: string;
    errors: Errors;
}) {
    return (
        <>
            <InputError message={errors['offer']} />
            <OfferPayFields terms={terms} errors={errors} />
            <VacancyField
                id="start_on"
                label="Fecha de inicio"
                error={errors['start_on']}
            >
                <DatePicker
                    id="start_on"
                    name="start_on"
                    min={today}
                    required
                    defaultValue={terms.startOn}
                    invalid={errors['start_on'] !== undefined}
                />
            </VacancyField>
            <VacancyField
                id="contract_type"
                label="Tipo de contrato"
                error={errors['contract_type']}
            >
                <Combobox
                    id="contract_type"
                    name="contract_type"
                    source={{ options: CONTRACT_TYPES }}
                    defaultValue={optionOf(CONTRACT_TYPES, terms.contractType)}
                    placeholder="Elige el contrato"
                />
            </VacancyField>
            <OfferProbationFields terms={terms} errors={errors} />
            <VacancyField
                id="conditions"
                label="Condiciones"
                optional
                hint="Prestaciones, bonos o lo que la persona debe saber antes de aceptar."
                error={errors['conditions']}
            >
                <Textarea
                    id="conditions"
                    name="conditions"
                    maxLength={2000}
                    defaultValue={terms.conditions}
                    aria-invalid={invalid(errors, 'conditions')}
                />
            </VacancyField>
            <VacancyField
                id="expires_on"
                label="La persona puede responder hasta"
                hint="Vence a las 23:59 de ese día."
                error={errors['expires_on']}
            >
                <DatePicker
                    id="expires_on"
                    name="expires_on"
                    min={today}
                    required
                    defaultValue={terms.expiresOn}
                    invalid={errors['expires_on'] !== undefined}
                />
            </VacancyField>
        </>
    );
}
