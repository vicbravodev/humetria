import Combobox from '@/components/humetria/combobox';
import VacancyField from '@/components/recruitment/vacancy-field';
import VacancySection from '@/components/recruitment/vacancy-section';
import { Badge } from '@/components/ui/badge';
import { Input } from '@/components/ui/input';
import { SALARY_UNITS } from '@/lib/recruitment/vacancies';
import { initialText, invalid, optionOf } from '@/lib/recruitment/vacancy-form';
import type { VacancyEditing } from '@/types';

type Errors = Partial<Record<string, string>>;
type Tabulator = { dailySalary: number; grade: string } | null;

const pesos = new Intl.NumberFormat('es-MX', {
    style: 'currency',
    currency: 'MXN',
    maximumFractionDigits: 2,
});
const WHY =
    'El rango sale en el anuncio: la NMX-R-025 lo pide y la gente se postula más cuando lo ve.';

/** Where the range comes from: the requisition fixed it, the tabulator gives it, or RH types it. */
function origin(locked: boolean, tabulator: Tabulator): string {
    if (locked) {
        return `La requisición aprobada fijó este rango. ${WHY}`;
    }

    return tabulator === null
        ? `Captura el rango que pagas. ${WHY}`
        : `El tabulador de Compensación da ${pesos.format(tabulator.dailySalary)} al día para ${tabulator.grade}; puedes ajustarlo. ${WHY}`;
}

/** «Salario»: the range and its period; fixed when a requisition set it. */
export default function VacancySalarySection({
    vacancy,
    tabulator,
    errors,
}: {
    vacancy: VacancyEditing;
    tabulator: Tabulator;
    errors: Errors;
}) {
    const locked = vacancy.locked;
    const unit = optionOf(SALARY_UNITS, vacancy.salaryUnit);

    return (
        <VacancySection
            id="vacancy-salary"
            title="Salario"
            badge={
                locked ? (
                    <Badge variant="secondary">Fijo por la requisición</Badge>
                ) : undefined
            }
            description={origin(locked, tabulator)}
        >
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
                        defaultValue={initialText(vacancy.salaryMin)}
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
                        defaultValue={initialText(vacancy.salaryMax)}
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
                            value={unit?.label}
                        />
                    ) : (
                        <Combobox
                            id="salary_unit"
                            name="salary_unit"
                            source={{ options: SALARY_UNITS }}
                            defaultValue={unit}
                            placeholder="Elige el periodo"
                        />
                    )}
                </VacancyField>
            </div>
        </VacancySection>
    );
}
