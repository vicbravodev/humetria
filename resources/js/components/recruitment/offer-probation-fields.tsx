import VacancyField from '@/components/recruitment/vacancy-field';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { invalid } from '@/lib/recruitment/vacancy-form';
import type { OfferTermsValues } from '@/types';

/** The probation of an offer: 30 days at most, or 180 for a management or specialist post (art. 39-A LFT). */
export default function OfferProbationFields({
    terms,
    errors,
}: {
    terms: OfferTermsValues;
    errors: Partial<Record<string, string>>;
}) {
    return (
        <>
            <VacancyField
                id="probation_days"
                label="Periodo de prueba, en días"
                hint="Hasta 30 días; hasta 180 para dirección o puestos técnicos especializados (art. 39-A LFT)."
                error={errors['probation_days']}
            >
                <Input
                    id="probation_days"
                    name="probation_days"
                    type="number"
                    min={0}
                    max={180}
                    defaultValue={String(terms.probationDays)}
                    aria-invalid={invalid(errors, 'probation_days')}
                />
            </VacancyField>
            <div className="flex items-start gap-3">
                <Checkbox
                    id="management_or_specialist"
                    name="management_or_specialist"
                    value="1"
                    className="mt-0.5"
                    defaultChecked={terms.managementOrSpecialist}
                />
                <Label
                    htmlFor="management_or_specialist"
                    className="font-normal"
                >
                    Es un puesto de dirección, gerencia o trabajo técnico
                    especializado
                </Label>
            </div>
        </>
    );
}
