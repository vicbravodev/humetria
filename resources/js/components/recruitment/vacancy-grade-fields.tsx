import Combobox from '@/components/humetria/combobox';
import VacancyField from '@/components/recruitment/vacancy-field';
import VacancyFixedValue from '@/components/recruitment/vacancy-fixed-value';
import { Input } from '@/components/ui/input';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { invalid, suggestionOf } from '@/lib/recruitment/vacancy-form';
import type { TabulatorSuggestion } from '@/lib/recruitment/vacancy-form';
import { serverSource } from '@/lib/server-options';
import { grades } from '@/routes/tenant/recruitment/options';
import type { VacancyEditing } from '@/types';

type Errors = Partial<Record<string, string>>;

/** The grade and the openings: chosen by RH, or fixed by the requisition the vacancy comes from. */
export default function VacancyGradeFields({
    vacancy,
    errors,
    onGrade,
}: {
    vacancy: VacancyEditing;
    errors: Errors;
    /** Called with the tabulator's figure of each grade chosen (null when it has none). */
    onGrade: (suggestion: TabulatorSuggestion | null) => void;
}) {
    const tenantSlug = useTenantSlug();

    if (vacancy.locked) {
        return (
            <>
                <VacancyFixedValue
                    id="job_grade_id"
                    label="Nivel del puesto"
                    value={vacancy.jobGrade?.label ?? 'Sin nivel'}
                />
                <VacancyFixedValue
                    id="openings_count"
                    label="Plazas"
                    value={String(vacancy.openingsCount)}
                />
            </>
        );
    }

    return (
        <>
            <VacancyField
                id="job_grade_id"
                label="Nivel del puesto"
                error={errors['job_grade_id']}
            >
                <Combobox
                    id="job_grade_id"
                    name="job_grade_id"
                    source={serverSource(grades.url(tenantSlug))}
                    defaultValue={vacancy.jobGrade ?? undefined}
                    placeholder="Elige un nivel"
                    invalid={errors['job_grade_id'] !== undefined}
                    onChange={(option) => onGrade(suggestionOf(option))}
                />
            </VacancyField>
            <VacancyField
                id="openings_count"
                label="Plazas"
                error={errors['openings_count']}
            >
                <Input
                    id="openings_count"
                    name="openings_count"
                    type="number"
                    min={1}
                    max={100}
                    defaultValue={vacancy.openingsCount}
                    aria-invalid={invalid(errors, 'openings_count')}
                />
            </VacancyField>
        </>
    );
}
