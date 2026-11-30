import { useState } from 'react';
import FormField from '@/components/form-field';
import InputError from '@/components/humetria/input-error';
import PillChoice from '@/components/humetria/pill-choice';
import ContractTermDate from '@/components/onboarding/contract-term-date';
import ContractTermField from '@/components/onboarding/contract-term-field';
import ContractTermSelect from '@/components/onboarding/contract-term-select';
import type { ContractTermsValues } from '@/types';

type Option = { value: string; label: string };

const YES_NO: { value: '1' | '0'; label: string }[] = [
    { value: '1', label: 'Sí' },
    { value: '0', label: 'No' },
];

/** The fields of «Completar contrato», by fraction of art. 25, starting from what the contract says today. */
export default function ContractTermsFields({
    terms,
    contractTypes,
    salaryUnits,
    errors,
}: {
    terms: ContractTermsValues;
    contractTypes: Option[];
    salaryUnits: Option[];
    errors: Partial<Record<string, string>>;
}) {
    const [management, setManagement] = useState<'1' | '0'>(
        terms.managementOrSpecialist ? '1' : '0',
    );

    return (
        <>
            <ContractTermSelect
                name="contract_type"
                label="Tipo de contrato (fr. II)"
                options={contractTypes}
                value={terms.contractType}
                error={errors['contract_type']}
            />
            <ContractTermDate
                name="ends_on"
                label="Fecha de término, si es por tiempo u obra determinados"
                value={terms.endsOn}
                error={errors['ends_on']}
            />
            <ContractTermField
                name="probation_days"
                label="Días de periodo de prueba"
                type="number"
                value={terms.probationDays?.toString() ?? null}
                error={errors['probation_days']}
            />
            <div className="grid gap-2">
                <PillChoice
                    name="management_or_specialist"
                    legend="¿Es un puesto de dirección o especializado?"
                    options={YES_NO}
                    value={management}
                    onChange={setManagement}
                />
                <InputError message={errors['management_or_specialist']} />
            </div>
            <ContractTermField
                name="services"
                label="Servicios que prestará (fr. III)"
                multiline
                value={terms.services}
                error={errors['services']}
            />
            <ContractTermField
                name="schedule"
                label="Jornada (fr. V)"
                multiline
                value={terms.schedule}
                error={errors['schedule']}
            />
            <div className="grid gap-4 sm:grid-cols-2">
                <FormField
                    idPrefix="contract"
                    name="salary"
                    label="Salario (fr. VI)"
                    pesos
                    defaultValue={terms.salary ?? ''}
                    error={errors['salary']}
                />
                <ContractTermSelect
                    name="salary_unit"
                    label="Por"
                    options={salaryUnits}
                    value={terms.salaryUnit}
                    error={errors['salary_unit']}
                />
            </div>
            <ContractTermField
                name="pay_day"
                label="Día de pago (fr. VII)"
                value={terms.payDay}
                error={errors['pay_day']}
                placeholder="Por quincena, los días 15 y último de cada mes"
            />
            <ContractTermField
                name="pay_place"
                label="Lugar o forma de pago (fr. VII)"
                value={terms.payPlace}
                error={errors['pay_place']}
                placeholder="Por transferencia a la cuenta que la persona designó"
            />
        </>
    );
}
