import { useState } from 'react';
import Combobox from '@/components/humetria/combobox';
import InputError from '@/components/humetria/input-error';
import OptionRows from '@/components/humetria/option-rows';
import VacancyField from '@/components/recruitment/vacancy-field';
import type { ProfileScheduling } from '@/types';

/**
 * Which interview stage it is and who interviews, from the team of the vacancy (members of the panel and hiring managers
 * of the portal). A vacancy with no team says where to add it.
 */
export default function CandidateInterviewTeam({
    scheduling,
    errors,
}: {
    scheduling: ProfileScheduling;
    errors: Partial<Record<string, string>>;
}) {
    const [chosen, setChosen] = useState<string[]>([]);
    const stage = scheduling.stages.find(
        (option) => option.value === scheduling.stageId,
    );

    return (
        <>
            {scheduling.stages.length > 1 ? (
                <VacancyField
                    id="interview-stage"
                    label="Etapa"
                    error={errors['stage_id']}
                >
                    <Combobox
                        id="interview-stage"
                        name="stage_id"
                        source={{ options: scheduling.stages }}
                        defaultValue={stage}
                        placeholder="Elige la etapa de entrevista"
                    />
                </VacancyField>
            ) : (
                <>
                    <input
                        type="hidden"
                        name="stage_id"
                        value={scheduling.stageId ?? ''}
                    />
                    <InputError message={errors['stage_id']} />
                </>
            )}
            {scheduling.team.length === 0 ? (
                <p className="text-muted-foreground">
                    La vacante aún no tiene entrevistadores. Agrégalos en
                    «Equipo» al editar la vacante.
                </p>
            ) : (
                <div className="grid gap-2">
                    <OptionRows
                        name="interviewers[]"
                        legend="¿Quién entrevista?"
                        shown
                        multiple
                        columns={1}
                        options={scheduling.team.map((person) => ({
                            value: person.value,
                            label: `${person.label} · ${person.hint}`,
                        }))}
                        value={chosen}
                        onChange={(value) =>
                            setChosen(Array.isArray(value) ? value : [value])
                        }
                    />
                    <InputError message={errors['interviewers']} />
                </div>
            )}
        </>
    );
}
