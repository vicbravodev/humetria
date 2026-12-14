import FormField from '@/components/form-field';
import DatePicker from '@/components/humetria/date-picker';
import InputError from '@/components/humetria/input-error';
import EmployeeAreaField from '@/components/organization/employee-area-field';
import EmployeeFormSection from '@/components/organization/employee-form-section';
import EmployeeGenderField from '@/components/organization/employee-gender-field';
import EmployeeManagerField from '@/components/organization/employee-manager-field';
import { Label } from '@/components/ui/label';
import { useToday } from '@/hooks/use-today';
import type { EmployeeChoices, SignupRequestRow } from '@/types';

/**
 * «Lo completas tú»: what RH adds to a request so the person is like anyone in Empleados, starting from what the
 * request and its link already say (the area of the link, the job and the sex the person wrote).
 */
export default function SignupApprovalFields({
    request,
    choices,
    errors,
}: {
    request: SignupRequestRow;
    choices: Pick<EmployeeChoices, 'areasUrl' | 'managersUrl' | 'genders'>;
    errors: Partial<Record<string, string>>;
}) {
    const today = useToday();

    return (
        <EmployeeFormSection title="Lo completas tú">
            <EmployeeAreaField
                error={errors['area']}
                choices={choices}
                employee={undefined}
                initial={request.area ?? ''}
            />
            <FormField
                idPrefix="employee"
                name="job_title"
                label="Puesto"
                defaultValue={request.job_title ?? undefined}
                maxLength={255}
                error={errors['job_title']}
            />
            <EmployeeGenderField
                legend="Sexo"
                genders={choices.genders}
                defaultValue={request.gender}
                error={errors['gender']}
            />
            <EmployeeManagerField
                error={errors['manager_id']}
                choices={choices}
                except={undefined}
                manager={null}
            />
            <FormField
                idPrefix="employee"
                name="employee_number"
                label="Número de empleado"
                optional
                maxLength={50}
                error={errors['employee_number']}
            />
            <div className="grid min-w-0 gap-2">
                <Label htmlFor="employee-hired_on" optional>
                    Fecha de ingreso
                </Label>
                <DatePicker
                    id="employee-hired_on"
                    name="hired_on"
                    defaultValue=""
                    max={today}
                    invalid={errors['hired_on'] !== undefined}
                    describedBy="employee-hired_on-error employee-hired_on-hint"
                />
                <InputError
                    id="employee-hired_on-error"
                    message={errors['hired_on']}
                />
                <p
                    id="employee-hired_on-hint"
                    className="text-caption text-muted-foreground"
                >
                    Déjala vacía si ya trabaja aquí desde antes. Si entra en
                    estos días y usas Ingreso, se abre su expediente de nuevo
                    ingreso.
                </p>
            </div>
        </EmployeeFormSection>
    );
}
