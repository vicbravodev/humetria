import Combobox from '@/components/humetria/combobox';
import CandidateProfileExisting from '@/components/recruitment/candidate-profile-existing';
import FormDialog from '@/components/humetria/form-dialog';
import InputError from '@/components/humetria/input-error';
import { Label } from '@/components/ui/label';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { serverSource } from '@/lib/server-options';
import { employees, internal } from '@/routes/tenant/recruitment/candidates';

/**
 * «Marcar como empleado interno»: the employee of the company the candidate is, among those who work in it today. Their
 * applications are tied to that person; nobody is told, their manager neither.
 */
export default function CandidateProfileInternalDialog({
    candidateId,
    open,
    onOpenChange,
}: {
    candidateId: string;
    open: boolean;
    onOpenChange: (open: boolean) => void;
}) {
    const tenantSlug = useTenantSlug();

    return (
        <FormDialog
            open={open}
            onOpenChange={onOpenChange}
            title="Marcar como empleado interno"
            description="Sus postulaciones quedan ligadas a esa persona de la plantilla. No se le avisa a nadie, tampoco a su jefe actual."
            form={internal.form({ tenant: tenantSlug, candidate: candidateId })}
            submit="Marcar"
        >
            {(errors) => (
                <div className="grid gap-2">
                    <Label htmlFor="internal-employee">Persona</Label>
                    <Combobox
                        id="internal-employee"
                        name="employee_id"
                        source={serverSource(employees.url(tenantSlug))}
                        placeholder="Busca por nombre o número"
                        invalid={errors['employee_id'] !== undefined}
                    />
                    {errors['existing_candidate'] === undefined ? (
                        <InputError message={errors['employee_id']} />
                    ) : (
                        <CandidateProfileExisting
                            candidateId={candidateId}
                            existingId={errors['existing_candidate']}
                            existingName={
                                errors['existing_candidate_name'] ?? ''
                            }
                        />
                    )}
                </div>
            )}
        </FormDialog>
    );
}
