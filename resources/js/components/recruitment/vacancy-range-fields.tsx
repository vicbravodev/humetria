import Combobox from '@/components/humetria/combobox';
import VacancyField from '@/components/recruitment/vacancy-field';
import { Input } from '@/components/ui/input';
import { SALARY_UNITS } from '@/lib/recruitment/vacancies';
import { invalid } from '@/lib/recruitment/vacancy-form';

type Errors = Partial<Record<string, string>>;

/** The range and its period, starting from what the section holds; disabled when a requisition fixed them. */
export default function VacancyRangeFields({
    range,
    locked,
    errors,
}: {
    range: {
        min: string;
        max: string;
        unit: { value: string; label: string } | undefined;
    };
    locked: boolean;
    errors: Errors;
}) {
    return (
        <div className="grid gap-5 sm:grid-cols-[repeat(auto-fit,minmax(200px,1fr))]">
            <VacancyField
                id="salary_min"
                label="Desde"
                error={errors['salary_min']}
            >
                <Input
                    id="salary_min"
                    name="salary_min"
                    type="number"
                    min={1}
                    step="0.01"
                    inputMode="decimal"
                    disabled={locked}
                    defaultValue={range.min}
                    aria-invalid={invalid(errors, 'salary_min')}
                />
            </VacancyField>
            <VacancyField
                id="salary_max"
                label="Hasta"
                error={errors['salary_max']}
            >
                <Input
                    id="salary_max"
                    name="salary_max"
                    type="number"
                    min={1}
                    step="0.01"
                    inputMode="decimal"
                    disabled={locked}
                    defaultValue={range.max}
                    aria-invalid={invalid(errors, 'salary_max')}
                />
            </VacancyField>
            <VacancyField
                id="salary_unit"
                label="Periodo"
                error={errors['salary_unit']}
            >
                {locked ? (
                    <Input
                        id="salary_unit"
                        disabled
                        readOnly
                        value={range.unit?.label}
                    />
                ) : (
                    <Combobox
                        id="salary_unit"
                        name="salary_unit"
                        source={{ options: SALARY_UNITS }}
                        defaultValue={range.unit}
                        placeholder="Elige el periodo"
                    />
                )}
            </VacancyField>
        </div>
    );
}
