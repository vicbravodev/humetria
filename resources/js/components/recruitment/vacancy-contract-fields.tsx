import Combobox from '@/components/humetria/combobox';
import VacancyField from '@/components/recruitment/vacancy-field';
import { Input } from '@/components/ui/input';
import { CONTRACT_TYPES, EMPLOYMENT_TYPES } from '@/lib/recruitment/vacancies';
import { initialText, invalid, optionOf } from '@/lib/recruitment/vacancy-form';
import type { VacancyEditing } from '@/types';

type Errors = Partial<Record<string, string>>;

/** How the job is held: its type of employment and of contract, its schedule and its probation. */
export default function VacancyContractFields({
    vacancy,
    errors,
}: {
    vacancy: VacancyEditing;
    errors: Errors;
}) {
    return (
        <>
            <VacancyField
                id="employment_type"
                label="Tipo de empleo"
                error={errors['employment_type']}
            >
                <Combobox
                    id="employment_type"
                    name="employment_type"
                    source={{ options: EMPLOYMENT_TYPES }}
                    defaultValue={optionOf(
                        EMPLOYMENT_TYPES,
                        vacancy.employmentType,
                    )}
                    placeholder="Elige el tipo"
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
                    defaultValue={optionOf(
                        CONTRACT_TYPES,
                        vacancy.contractType,
                    )}
                    placeholder="Elige el contrato"
                />
            </VacancyField>
            <VacancyField
                id="schedule"
                label="Horario o turno"
                hint="Por ejemplo: lunes a viernes de 7 a 15 h, o turnos rotativos."
                error={errors['schedule']}
            >
                <Input
                    id="schedule"
                    name="schedule"
                    maxLength={120}
                    defaultValue={initialText(vacancy.schedule)}
                    aria-invalid={invalid(errors, 'schedule')}
                />
            </VacancyField>
            <VacancyField
                id="probation_days"
                label="Periodo de prueba, en días"
                hint="Hasta 30 días; hasta 180 para dirección o puestos técnicos especializados."
                error={errors['probation_days']}
            >
                <Input
                    id="probation_days"
                    name="probation_days"
                    type="number"
                    min={0}
                    max={180}
                    defaultValue={initialText(vacancy.probationDays)}
                    aria-invalid={invalid(errors, 'probation_days')}
                />
            </VacancyField>
        </>
    );
}
