import { useState } from 'react';
import Combobox from '@/components/humetria/combobox';
import PillChoice from '@/components/humetria/pill-choice';
import VacancyField from '@/components/recruitment/vacancy-field';
import VacancyInterviewers from '@/components/recruitment/vacancy-interviewers';
import VacancySection from '@/components/recruitment/vacancy-section';
import { optionOf } from '@/lib/recruitment/vacancy-form';
import type { VacancyEditing, VacancyPerson } from '@/types';

type Errors = Partial<Record<string, string>>;

const YES_NO: { value: '1' | '0'; label: string }[] = [
    { value: '1', label: 'Sí' },
    { value: '0', label: 'No' },
];

/** «Equipo»: who hires, who interviews and whether the AI helps with this vacancy (only while the company may use it). */
export default function VacancyTeamSection({
    vacancy,
    people,
    errors,
}: {
    vacancy: VacancyEditing;
    people: {
        hiringManagers: VacancyPerson[];
        interviewers: VacancyPerson[];
        aiAvailable: boolean;
    };
    errors: Errors;
}) {
    const [ai, setAi] = useState<'1' | '0'>(vacancy.aiEnabled ? '1' : '0');

    return (
        <VacancySection id="vacancy-team" title="Equipo">
            <div className="max-w-[480px]">
                <VacancyField
                    id="hiring_manager_employee_id"
                    label="Jefe que contrata"
                    hint="Solo aparecen quienes tienen la marca «Jefe que contrata»."
                    error={errors['hiring_manager_employee_id']}
                >
                    <Combobox
                        id="hiring_manager_employee_id"
                        name="hiring_manager_employee_id"
                        source={{
                            options: [
                                { value: '', label: 'Sin jefe que contrata' },
                                ...people.hiringManagers,
                            ],
                        }}
                        defaultValue={optionOf(
                            people.hiringManagers,
                            vacancy.hiringManagerEmployeeId,
                        )}
                        placeholder="Busca a un jefe que contrata"
                    />
                </VacancyField>
            </div>
            <VacancyInterviewers
                initial={vacancy.interviewers}
                people={people.interviewers}
                error={errors['interviewers.0'] ?? errors['interviewers']}
            />
            {people.aiAvailable ? (
                <div className="flex flex-col gap-2">
                    <PillChoice
                        name="ai_enabled"
                        legend="¿Usar la IA de apoyo en esta vacante?"
                        options={YES_NO}
                        value={ai}
                        onChange={setAi}
                    />
                    <p className="max-w-[620px] text-sm text-muted-foreground">
                        Lee el CV sin nombre, foto, edad, sexo ni datos de
                        contacto. Nunca mueve ni rechaza una postulación.
                    </p>
                </div>
            ) : (
                <input type="hidden" name="ai_enabled" value={ai} />
            )}
        </VacancySection>
    );
}
