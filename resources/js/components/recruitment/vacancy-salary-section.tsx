import { useState } from 'react';
import VacancyRangeFields from '@/components/recruitment/vacancy-range-fields';
import VacancySection from '@/components/recruitment/vacancy-section';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { SALARY_UNITS } from '@/lib/recruitment/vacancies';
import { initialText, optionOf } from '@/lib/recruitment/vacancy-form';
import type { TabulatorSuggestion } from '@/lib/recruitment/vacancy-form';
import type { VacancyEditing } from '@/types';

type Errors = Partial<Record<string, string>>;

const pesos = new Intl.NumberFormat('es-MX', {
    style: 'currency',
    currency: 'MXN',
    maximumFractionDigits: 2,
});
const WHY =
    'El rango sale en el anuncio: la NMX-R-025 lo pide y la gente se postula más cuando lo ve.';

/** Where the range comes from: the requisition fixed it, or RH types it, with the tabulator's figure to use if it wants. */
function origin(
    locked: boolean,
    suggestion: TabulatorSuggestion | null,
): string {
    if (locked) {
        return `La requisición aprobada fijó este rango. ${WHY}`;
    }

    return suggestion === null
        ? `Captura el rango que pagas. ${WHY}`
        : `El tabulador de Compensación da ${pesos.format(suggestion.dailySalary)} al día para ${suggestion.grade}. ${WHY}`;
}

/**
 * «Salario»: the range and its period; fixed when a requisition set it. With the tabulator's figure for the grade, RH can
 * use it as the range with one button; nothing is filled until it does.
 */
export default function VacancySalarySection({
    vacancy,
    suggestion,
    errors,
}: {
    vacancy: VacancyEditing;
    suggestion: TabulatorSuggestion | null;
    errors: Errors;
}) {
    const locked = vacancy.locked;
    const [range, setRange] = useState({
        min: initialText(vacancy.salaryMin),
        max: initialText(vacancy.salaryMax),
        unit: optionOf(SALARY_UNITS, vacancy.salaryUnit),
        version: 0,
    });
    const useTabulator = (daily: number) =>
        setRange({
            min: String(daily),
            max: String(daily),
            unit: optionOf(SALARY_UNITS, 'DAY'),
            version: range.version + 1,
        });

    return (
        <VacancySection
            id="vacancy-salary"
            title="Salario"
            badge={
                locked ? (
                    <Badge variant="secondary">Fijo por la requisición</Badge>
                ) : undefined
            }
            description={origin(locked, suggestion)}
        >
            {!locked && suggestion !== null && (
                <Button
                    type="button"
                    variant="outline"
                    className="self-start"
                    onClick={() => useTabulator(suggestion.dailySalary)}
                >
                    Usar el tabulador: {pesos.format(suggestion.dailySalary)} al
                    día
                </Button>
            )}
            <VacancyRangeFields
                key={range.version}
                range={range}
                locked={locked}
                errors={errors}
            />
        </VacancySection>
    );
}
