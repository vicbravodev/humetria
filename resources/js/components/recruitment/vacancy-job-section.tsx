import { useState } from 'react';
import ChoiceField from '@/components/humetria/choice-field';
import Combobox from '@/components/humetria/combobox';
import VacancyContractFields from '@/components/recruitment/vacancy-contract-fields';
import VacancyField from '@/components/recruitment/vacancy-field';
import VacancyGradeFields from '@/components/recruitment/vacancy-grade-fields';
import VacancySection from '@/components/recruitment/vacancy-section';
import { Input } from '@/components/ui/input';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { WORK_MODES } from '@/lib/recruitment/vacancies';
import { initialText, invalid } from '@/lib/recruitment/vacancy-form';
import { serverSource } from '@/lib/server-options';
import { areas, centers } from '@/routes/tenant/recruitment/options';
import type { TabulatorSuggestion } from '@/lib/recruitment/vacancy-form';
import type { VacancyEditing } from '@/types';

type Errors = Partial<Record<string, string>>;

/** «Puesto»: the title, its grade and openings, where and how it is worked, and its contract. */
export default function VacancyJobSection({
    vacancy,
    errors,
    onGrade,
}: {
    vacancy: VacancyEditing;
    errors: Errors;
    onGrade: (suggestion: TabulatorSuggestion | null) => void;
}) {
    const tenantSlug = useTenantSlug();
    const [mode, setMode] = useState(initialText(vacancy.workMode));
    const area =
        vacancy.area === null
            ? undefined
            : { value: vacancy.area, label: vacancy.area };

    return (
        <VacancySection id="vacancy-job" title="Puesto">
            <VacancyField
                id="title"
                label="Nombre del puesto"
                error={errors['title']}
            >
                <Input
                    id="title"
                    name="title"
                    maxLength={160}
                    defaultValue={vacancy.title}
                    aria-invalid={invalid(errors, 'title')}
                />
            </VacancyField>
            <div className="grid gap-5 sm:grid-cols-[repeat(auto-fit,minmax(240px,1fr))]">
                <VacancyGradeFields
                    vacancy={vacancy}
                    errors={errors}
                    onGrade={onGrade}
                />
                <VacancyField
                    id="work_center_id"
                    label="Centro de trabajo"
                    error={errors['work_center_id']}
                >
                    <Combobox
                        id="work_center_id"
                        name="work_center_id"
                        source={serverSource(centers.url(tenantSlug))}
                        defaultValue={vacancy.workCenter ?? undefined}
                        placeholder="Elige un centro"
                        invalid={errors['work_center_id'] !== undefined}
                    />
                </VacancyField>
                <VacancyField id="area" label="Área" error={errors['area']}>
                    <Combobox
                        id="area"
                        name="area"
                        source={serverSource(areas.url(tenantSlug), [], {
                            byName: true,
                        })}
                        defaultValue={area}
                        placeholder="Elige un área"
                    />
                </VacancyField>
                <VacancyContractFields vacancy={vacancy} errors={errors} />
            </div>
            <ChoiceField
                name="work_mode"
                legend="Modalidad"
                columns={3}
                options={WORK_MODES}
                value={mode}
                onChange={setMode}
                error={errors['work_mode']}
            />
        </VacancySection>
    );
}
