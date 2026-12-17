import FormField from '@/components/form-field';
import EmployeeCurpField from '@/components/organization/employee-curp-field';
import EmployeeFormSection from '@/components/organization/employee-form-section';
import EmployeeGenderField from '@/components/organization/employee-gender-field';
import EmployeePayScaleFields from '@/components/organization/employee-pay-scale-fields';
import EmployeePlaceFields from '@/components/organization/employee-place-fields';
import UnionEmployeeFormFields from '@/components/organization/union-employee-form-fields';
import PhoneField from '@/components/phone-field';
import { useIsUnion } from '@/hooks/use-is-union';
import type { EmployeeChoices, EmployeeRow } from '@/types';
import Notice from '@/components/humetria/notice';

/**
 * The fields of an employee, in groups: the person, where they work, the pay scale and how the surveys reach them. A
 * union's people have their own, shorter form.
 */
export default function EmployeeFormFields({
    errors,
    choices,
    employee,
}: {
    errors: Partial<Record<string, string>>;
    choices: EmployeeChoices;
    employee?: EmployeeRow;
}) {
    const union = useIsUnion();
    const text = (
        name: 'name' | 'email' | 'job_title' | 'employee_number',
    ) => ({
        name,
        idPrefix: 'employee',
        defaultValue: employee?.[name] ?? undefined,
        error: errors[name],
    });

    if (union) {
        return (
            <UnionEmployeeFormFields
                errors={errors}
                choices={choices}
                {...(employee === undefined ? {} : { employee })}
            />
        );
    }

    return (
        <div className="grid gap-8">
            <EmployeeFormSection title="Persona">
                <FormField
                    {...text('name')}
                    label="Nombre completo"
                    required
                    maxLength={200}
                />
                <div className="grid items-start gap-4 sm:grid-cols-2">
                    <FormField
                        {...text('job_title')}
                        label="Puesto"
                        required
                        maxLength={150}
                    />
                    <FormField
                        {...text('employee_number')}
                        label="Número de empleado"
                        optional
                        maxLength={50}
                    />
                </div>
                <EmployeeCurpField
                    tail={employee?.curp_tail ?? null}
                    due={choices.curpDue}
                    error={errors['curp']}
                    pending={
                        employee !== undefined && employee.curp_tail === null
                    }
                />
                <EmployeeGenderField
                    genders={choices.genders}
                    defaultValue={employee?.gender}
                    error={errors['gender']}
                />
            </EmployeeFormSection>
            <EmployeePlaceFields
                errors={errors}
                choices={choices}
                employee={employee}
            />
            <EmployeePayScaleFields
                errors={errors}
                choices={choices}
                employee={employee}
            />
            <EmployeeFormSection title="Por dónde le llegan las encuestas">
                <FormField
                    {...text('email')}
                    label="Correo"
                    type="email"
                    maxLength={255}
                />
                <PhoneField
                    name="mobile"
                    idPrefix="employee"
                    label="Celular"
                    defaultValue={employee?.mobile}
                    error={errors['mobile']}
                />
                <p className="-mt-2 text-caption text-muted-foreground">
                    Con al menos uno de los dos basta. Hoy el enlace de la
                    encuesta se envía por correo.
                </p>
            </EmployeeFormSection>
            <Notice tone="confidential">
                Sus respuestas serán confidenciales: RH solo verá resultados de
                grupos.
            </Notice>
        </div>
    );
}
