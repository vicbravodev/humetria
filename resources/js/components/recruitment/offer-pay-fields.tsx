import Combobox from '@/components/humetria/combobox';
import VacancyField from '@/components/recruitment/vacancy-field';
import { Input } from '@/components/ui/input';
import { SALARY_UNITS } from '@/lib/recruitment/vacancies';
import { invalid, optionOf } from '@/lib/recruitment/vacancy-form';
import type { OfferTermsValues } from '@/types';

/** The pay of an offer: how much, in pesos, and per what; under it, the vacancy's range when it has one. */
export default function OfferPayFields({
    terms,
    errors,
}: {
    terms: OfferTermsValues;
    errors: Partial<Record<string, string>>;
}) {
    return (
        <div className="grid gap-4 sm:grid-cols-2">
            <VacancyField
                id="salary"
                label="Salario, en pesos"
                hint={terms.range ?? undefined}
                error={errors['salary']}
            >
                <Input
                    id="salary"
                    name="salary"
                    type="number"
                    inputMode="decimal"
                    min={1}
                    step="0.01"
                    defaultValue={terms.salary > 0 ? String(terms.salary) : ''}
                    aria-invalid={invalid(errors, 'salary')}
                />
            </VacancyField>
            <VacancyField
                id="salary_unit"
                label="Por"
                error={errors['salary_unit']}
            >
                <Combobox
                    id="salary_unit"
                    name="salary_unit"
                    source={{ options: SALARY_UNITS }}
                    defaultValue={optionOf(SALARY_UNITS, terms.salaryUnit)}
                    placeholder="Elige la unidad"
                />
            </VacancyField>
        </div>
    );
}
